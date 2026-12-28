<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Unit\Provider;

use KaririCode\EventDispatcher\Core\Event;
use KaririCode\EventDispatcher\Exception\EdCode;
use KaririCode\EventDispatcher\Exception\InvalidListenerException;
use KaririCode\EventDispatcher\Exception\ListenerResolutionException;
use KaririCode\EventDispatcher\Exception\ProviderException;
use KaririCode\EventDispatcher\Provider\ContainerProvider;
use KaririCode\EventDispatcher\Tests\Fixture\DomainEvent;
use KaririCode\EventDispatcher\Tests\Fixture\GenericEvent;
use KaririCode\EventDispatcher\Tests\Fixture\PaymentReceived;
use KaririCode\EventDispatcher\Tests\Fixture\UserCreated;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

final class ContainerProviderTest extends TestCase
{
    #[Test]
    public function resolvesInvokableServiceFromContainer(): void
    {
        $handler = new class {
            public bool $invoked = false;

            public function __invoke(GenericEvent $event): void
            {
                $this->invoked = true;
            }
        };

        $container = $this->createMock(ContainerInterface::class);
        $container->method('get')
            ->with('my.handler')
            ->willReturn($handler);

        $provider = new ContainerProvider($container);
        $provider->listen(GenericEvent::class, 'my.handler');

        $event = new GenericEvent();
        foreach ($provider->getListenersForEvent($event) as $listener) {
            $listener($event);
        }

        self::assertTrue($handler->invoked);
    }

    #[Test]
    public function resolvesNamedMethodFromContainer(): void
    {
        $service = new class {
            public bool $handled = false;

            public function handleEvent(UserCreated $event): void
            {
                $this->handled = true;
            }
        };

        $container = $this->createMock(ContainerInterface::class);
        $container->method('get')
            ->with('user.service')
            ->willReturn($service);

        $provider = new ContainerProvider($container);
        $provider->listen(UserCreated::class, 'user.service', 'handleEvent');

        $event = new UserCreated(1, 'a@b.com');
        foreach ($provider->getListenersForEvent($event) as $listener) {
            $listener($event);
        }

        self::assertTrue($service->handled);
    }

    #[Test]
    public function priorityOrderingOfContainerListeners(): void
    {
        $order = [];

        $lowHandler = new class ($order) {
            public function __construct(private array &$order) {}

            public function __invoke(): void
            {
                $this->order[] = 'low';
            }
        };

        $highHandler = new class ($order) {
            public function __construct(private array &$order) {}

            public function __invoke(): void
            {
                $this->order[] = 'high';
            }
        };

        $container = $this->createMock(ContainerInterface::class);
        $container->method('get')
            ->willReturnMap([
                ['low.handler', $lowHandler],
                ['high.handler', $highHandler],
            ]);

        $provider = new ContainerProvider($container);
        $provider->listen(GenericEvent::class, 'low.handler', priority: -10);
        $provider->listen(GenericEvent::class, 'high.handler', priority: 100);

        foreach ($provider->getListenersForEvent(new GenericEvent()) as $listener) {
            $listener(new GenericEvent());
        }

        self::assertSame(['high', 'low'], $order);
    }

    #[Group('fail-closed')]
    #[Test]
    public function resolutionFailureThrowsProviderException(): void
    {
        $container = $this->createMock(ContainerInterface::class);
        $container->method('get')
            ->willThrowException(new \RuntimeException('not found'));

        $provider = new ContainerProvider($container);
        $provider->listen(GenericEvent::class, 'missing.service');

        $this->expectException(ListenerResolutionException::class);
        $this->expectExceptionCode(EdCode::ListenerResolutionFailed->value);

        iterator_to_array($provider->getListenersForEvent(new GenericEvent()));
    }

    #[Test]
    public function noListenersForUnregisteredEvent(): void
    {
        $container = $this->createMock(ContainerInterface::class);
        $provider = new ContainerProvider($container);

        $listeners = iterator_to_array($provider->getListenersForEvent(new GenericEvent()));
        self::assertEmpty($listeners);
    }

    /**
     * Regression (4.0.x): only exact class names matched, violating the
     * PSR-14 rule that parent types are treated like the event's own type.
     */
    #[Test]
    public function parentClassAndInterfaceBindingsMatch(): void
    {
        $calls = [];
        $services = [
            'base' => static function () use (&$calls): void {
                $calls[] = 'base';
            },
            'iface' => static function () use (&$calls): void {
                $calls[] = 'iface';
            },
        ];
        $container = $this->createMock(ContainerInterface::class);
        $container->method('get')->willReturnCallback(static fn(string $id): \Closure => $services[$id]);

        $provider = new ContainerProvider($container);
        $provider->listen(Event::class, 'base');
        $provider->listen(DomainEvent::class, 'iface', priority: 10);

        foreach ($provider->getListenersForEvent(new PaymentReceived('pay-1')) as $listener) {
            $listener(new PaymentReceived('pay-1'));
        }

        self::assertSame(['iface', 'base'], $calls);
    }

    #[Group('fail-closed')]
    #[Test]
    public function nonCallableServiceFailsFast(): void
    {
        $container = $this->createMock(ContainerInterface::class);
        $container->method('get')->willReturn(new \stdClass());
        $provider = new ContainerProvider($container);
        $provider->listen(GenericEvent::class, 'svc', 'missingMethod');

        $this->expectException(InvalidListenerException::class);
        $this->expectExceptionCode(EdCode::InvalidListenerMethod->value);

        iterator_to_array($provider->getListenersForEvent(new GenericEvent()));
    }

    #[Test]
    public function defaultPriorityAndFifoAmongEqualPriorities(): void
    {
        $calls = [];
        $container = $this->createMock(ContainerInterface::class);
        $container->method('get')->willReturnCallback(static function (string $id) use (&$calls): \Closure {
            return static function () use ($id, &$calls): void {
                $calls[] = $id;
            };
        });
        $provider = new ContainerProvider($container);
        $provider->listen(GenericEvent::class, 'a', priority: 0);
        $provider->listen(GenericEvent::class, 'b');
        $provider->listen(GenericEvent::class, 'c', priority: 0);
        $provider->listen(GenericEvent::class, 'x', priority: 7);
        $provider->listen(GenericEvent::class, 'y', priority: 7);

        foreach ($provider->getListenersForEvent(new GenericEvent()) as $listener) {
            $listener(new GenericEvent());
        }

        self::assertSame(['x', 'y', 'a', 'b', 'c'], $calls);
    }

    #[Group('fail-closed')]
    #[Test]
    public function invalidMethodIsNamedInTheMessage(): void
    {
        $container = $this->createMock(ContainerInterface::class);
        $container->method('get')->willReturn(new \stdClass());
        $provider = new ContainerProvider($container);
        $provider->listen(GenericEvent::class, 'svc', 'missingMethod');

        $this->expectExceptionMessage('svc::missingMethod');

        iterator_to_array($provider->getListenersForEvent(new GenericEvent()));
    }
}
