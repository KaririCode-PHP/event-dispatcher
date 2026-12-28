<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Integration;

use KaririCode\EventDispatcher\Core\EventDispatcher;
use KaririCode\EventDispatcher\Core\LazyListener;
use KaririCode\EventDispatcher\Core\ListenerProvider;
use KaririCode\EventDispatcher\Exception\EdCode;
use KaririCode\EventDispatcher\Exception\InvalidListenerException;
use KaririCode\EventDispatcher\Exception\ProviderException;
use KaririCode\EventDispatcher\Integration\ConfiguratorBridge;
use KaririCode\EventDispatcher\Tests\Fixture\GenericEvent;
use KaririCode\EventDispatcher\Tests\Fixture\OrderPlaced;
use KaririCode\EventDispatcher\Tests\Fixture\OrderSubscriber;
use KaririCode\EventDispatcher\Tests\Fixture\ProviderThatFills;
use KaririCode\EventDispatcher\Tests\Fixture\SendWelcomeEmail;
use KaririCode\EventDispatcher\Tests\Fixture\UserCreated;
use KaririCode\EventDispatcher\Tests\Fixture\UserLifecycleHandler;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

final class ConfiguratorBridgeTest extends TestCase
{
    #[Test]
    public function registersListenersFromConfigWithContainer(): void
    {
        $handler = new SendWelcomeEmail();

        $container = $this->createMock(ContainerInterface::class);
        $container->method('has')->willReturn(true);
        $container->method('get')
            ->with(SendWelcomeEmail::class)
            ->willReturn($handler);

        $provider = new ListenerProvider();
        $bridge = new ConfiguratorBridge($provider, $container);

        $registered = $bridge->registerFromConfig([
            'listeners' => [
                UserCreated::class => [
                    ['service' => SendWelcomeEmail::class, 'priority' => 100],
                ],
            ],
        ]);

        self::assertSame(1, $registered);
        self::assertSame(1, $provider->listenerCount(UserCreated::class));

        // Verify listener actually fires via container
        $dispatcher = new EventDispatcher($provider);
        $dispatcher->dispatch(new UserCreated(1, 'test@test.com'));
        self::assertTrue($handler->invoked);
    }

    #[Test]
    public function countsTheListenersOfEveryEventType(): void
    {
        $provider = new ListenerProvider();
        $bridge = new ConfiguratorBridge($provider);

        $registered = $bridge->registerFromConfig([
            'listeners' => [
                UserCreated::class => [['service' => SendWelcomeEmail::class], ['service' => UserLifecycleHandler::class, 'method' => 'onCreated']],
                OrderPlaced::class => [['service' => SendWelcomeEmail::class]],
            ],
        ]);

        self::assertSame(3, $registered);
        self::assertSame(2, $provider->listenerCount(UserCreated::class));
        self::assertSame(1, $provider->listenerCount(OrderPlaced::class));
    }

    #[Test]
    public function registersSubscribersFromConfig(): void
    {
        $subscriber = new OrderSubscriber();

        $container = $this->createMock(ContainerInterface::class);
        $container->method('has')->willReturn(true);
        $container->method('get')
            ->with(OrderSubscriber::class)
            ->willReturn($subscriber);

        $provider = new ListenerProvider();
        $bridge = new ConfiguratorBridge($provider, $container);

        $registered = $bridge->registerFromConfig([
            'subscribers' => [
                OrderSubscriber::class,
            ],
        ]);

        self::assertGreaterThan(0, $registered);

        $dispatcher = new EventDispatcher($provider);
        $dispatcher->dispatch(new OrderPlaced('ORD-1', 99.99));
        self::assertTrue($subscriber->placedHandled);
    }

    #[Test]
    public function mixedListenersAndSubscribers(): void
    {
        $handler = new SendWelcomeEmail();
        $subscriber = new OrderSubscriber();

        $container = $this->createMock(ContainerInterface::class);
        $container->method('has')->willReturn(true);
        $container->method('get')
            ->willReturnMap([
                [SendWelcomeEmail::class, $handler],
                [OrderSubscriber::class, $subscriber],
            ]);

        $provider = new ListenerProvider();
        $bridge = new ConfiguratorBridge($provider, $container);

        $registered = $bridge->registerFromConfig([
            'listeners' => [
                UserCreated::class => [
                    ['service' => SendWelcomeEmail::class, 'priority' => 50],
                ],
            ],
            'subscribers' => [
                OrderSubscriber::class,
            ],
        ]);

        self::assertGreaterThan(1, $registered);
    }

    #[Test]
    public function emptyConfigRegistersNothing(): void
    {
        $provider = new ListenerProvider();
        $bridge = new ConfiguratorBridge($provider);

        $registered = $bridge->registerFromConfig([]);

        self::assertSame(0, $registered);
        self::assertSame(0, $provider->listenerCount());
    }

    /**
     * @return iterable<string, array{array<mixed>, string}>
     */
    public static function malformedConfigs(): iterable
    {
        yield 'listeners not an array' => [['listeners' => 'x'], 'listeners'];
        yield 'bindings not a list' => [['listeners' => [GenericEvent::class => 'svc']], 'listeners.' . GenericEvent::class];
        yield 'missing service' => [['listeners' => [GenericEvent::class => [['method' => 'run']]]], '.0'];
        yield 'string priority' => [['listeners' => [GenericEvent::class => [['service' => 'svc', 'priority' => 'high']]]], '.0'];
        yield 'subscriber not a string' => [['subscribers' => [42]], 'subscribers.0'];
    }

    /**
     * Regression (4.0.x): malformed entries raised PHP warnings or were
     * skipped silently.
     *
     * @param array<mixed> $config
     */
    #[DataProvider('malformedConfigs')]
    #[Group('fail-closed')]
    #[Test]
    public function malformedConfigurationFailsFastWithPath(array $config, string $pathFragment): void
    {
        try {
            (new ConfiguratorBridge(new ListenerProvider()))->registerFromConfig($config);
            self::fail('Expected ProviderException');
        } catch (ProviderException $e) {
            self::assertSame(EdCode::InvalidConfiguration->value, $e->getCode());
            self::assertStringContainsString($pathFragment, $e->getMessage());
        }
    }

    #[Group('fail-closed')]
    #[Test]
    public function aRefusedConfigurationValueStaysOutOfTheMessage(): void
    {
        $config = ['listeners' => [GenericEvent::class => [['service' => 'svc', 'priority' => 'canary-7f3a9c']]]];

        try {
            (new ConfiguratorBridge(new ListenerProvider()))->registerFromConfig($config);
            self::fail('Expected ProviderException');
        } catch (ProviderException $e) {
            self::assertStringNotContainsString('canary-7f3a9c', $e->getMessage());
        }
    }

    #[Group('fail-closed')]
    #[Test]
    public function nonSubscriberClassFailsFast(): void
    {
        $this->expectException(InvalidListenerException::class);
        $this->expectExceptionCode(EdCode::NotASubscriber->value);

        (new ConfiguratorBridge(new ListenerProvider()))->registerFromConfig(['subscribers' => [\stdClass::class]]);
    }

    #[Group('fail-closed')]
    #[Test]
    public function unknownListenerClassFailsFastWithoutContainer(): void
    {
        $this->expectException(InvalidListenerException::class);
        $this->expectExceptionCode(EdCode::ListenerClassNotFound->value);

        (new ConfiguratorBridge(new ListenerProvider()))->registerFromConfig([
            'listeners' => [GenericEvent::class => [['service' => 'App\\Missing\\Listener']]],
        ]);
    }

    /**
     * With a container, services are resolved on first dispatch and keep
     * their own identity (4.0.x wrapped them in anonymous closures).
     */
    #[Test]
    public function containerListenersAreLazyAndNamedAfterTheService(): void
    {
        $resolved = 0;
        $container = $this->createMock(ContainerInterface::class);
        $container->method('get')->willReturnCallback(static function () use (&$resolved): object {
            ++$resolved;

            return new class {
                public bool $ran = false;

                public function handle(GenericEvent $event): void
                {
                    $event->handled = true;
                }
            };
        });
        $provider = new ListenerProvider();

        (new ConfiguratorBridge($provider, $container))->registerFromConfig([
            'listeners' => [GenericEvent::class => [['service' => 'app.audit', 'method' => 'handle']]],
        ]);

        self::assertSame(0, $resolved, 'nothing is resolved at registration time');

        $listeners = iterator_to_array($provider->getListenersForEvent(new GenericEvent()), false);
        self::assertInstanceOf(LazyListener::class, $listeners[0]);
        self::assertSame('app.audit::handle', $listeners[0]->listenerName);

        $event = new GenericEvent();
        (new EventDispatcher($provider))->dispatch($event);

        self::assertTrue($event->handled);
        self::assertSame(1, $resolved);
    }

    #[Group('fail-closed')]
    #[Test]
    public function subscribersMustBeAList(): void
    {
        $this->expectException(ProviderException::class);
        $this->expectExceptionCode(EdCode::InvalidConfiguration->value);
        $this->expectExceptionMessage("at 'subscribers': expected a list of subscriber class names");

        (new ConfiguratorBridge(new ListenerProvider()))->registerFromConfig(['subscribers' => 'App\\Subscriber']);
    }

    #[Test]
    public function listenersWithoutContainerAreInstantiatedAtRegistration(): void
    {
        $provider = new ListenerProvider();

        $registered = (new ConfiguratorBridge($provider))->registerFromConfig([
            'listeners' => [
                UserCreated::class => [
                    ['service' => SendWelcomeEmail::class],
                    ['service' => UserLifecycleHandler::class, 'method' => 'onCreated', 'priority' => -5],
                ],
            ],
        ]);

        self::assertSame(2, $registered);
        $listeners = iterator_to_array($provider->getListenersForEvent(new UserCreated(1, 'a@b.c')), false);
        self::assertInstanceOf(SendWelcomeEmail::class, $listeners[0]);
        self::assertIsArray($listeners[1]);
        self::assertInstanceOf(UserLifecycleHandler::class, $listeners[1][0]);
        self::assertSame('onCreated', $listeners[1][1]);
    }

    #[Group('fail-closed')]
    #[Test]
    public function unknownMethodWithoutContainerFailsFast(): void
    {
        $this->expectException(InvalidListenerException::class);
        $this->expectExceptionCode(EdCode::InvalidListenerMethod->value);

        (new ConfiguratorBridge(new ListenerProvider()))->registerFromConfig([
            'listeners' => [UserCreated::class => [['service' => SendWelcomeEmail::class, 'method' => 'missing']]],
        ]);
    }

    #[Test]
    public function bindingWithoutPriorityDefaultsToZero(): void
    {
        $provider = new ListenerProvider();
        $first = static function (): void {};
        $provider->listen(UserCreated::class, $first, 0);

        (new ConfiguratorBridge($provider))->registerFromConfig([
            'listeners' => [UserCreated::class => [['service' => SendWelcomeEmail::class]]],
        ]);
        $last = static function (): void {};
        $provider->listen(UserCreated::class, $last, 0);

        $listeners = iterator_to_array($provider->getListenersForEvent(new UserCreated(1, 'a@b.c')), false);

        self::assertSame($first, $listeners[0]);
        self::assertInstanceOf(SendWelcomeEmail::class, $listeners[1]);
        self::assertSame($last, $listeners[2]);
    }

    #[Test]
    public function countsBindingsOfEverySubscriber(): void
    {
        $registered = (new ConfiguratorBridge(new ListenerProvider()))->registerFromConfig([
            'subscribers' => [OrderSubscriber::class],
        ]);

        self::assertSame(2, $registered);
    }

    #[Group('fail-closed')]
    #[Test]
    public function aMalformedEntryRegistersNothing(): void
    {
        $provider = new ListenerProvider();

        try {
            (new ConfiguratorBridge($provider))->registerFromConfig([
                'listeners' => [UserCreated::class => [['service' => SendWelcomeEmail::class], ['service' => 42]]],
            ]);
            self::fail('A malformed entry was accepted.');
        } catch (ProviderException $invalid) {
            self::assertSame('listeners.' . UserCreated::class . '.1', $invalid->path);
        }

        self::assertSame(0, $provider->listenerCount());
    }

    #[Group('fail-closed')]
    #[Test]
    public function aRepeatedBindingIsRefusedBeforeAnythingIsRegistered(): void
    {
        $provider = new ListenerProvider();
        $bridge = new ConfiguratorBridge($provider, refuseRepeats: true);
        $bridge->registerFromConfig(['listeners' => [UserCreated::class => [['service' => SendWelcomeEmail::class]]]]);
        $repeats = [
            'listeners.' . UserCreated::class . '.1' => ['listeners' => [UserCreated::class => [
                ['service' => UserLifecycleHandler::class, 'method' => 'onCreated'],
                ['service' => SendWelcomeEmail::class],
            ]]],
            'subscribers.1' => ['subscribers' => [OrderSubscriber::class, OrderSubscriber::class]],
        ];

        foreach ($repeats as $path => $config) {
            try {
                $bridge->registerFromConfig($config);
                self::fail("The repeat at {$path} was accepted.");
            } catch (ProviderException $repeated) {
                self::assertSame($path, $repeated->path);
            }
        }

        self::assertSame(1, $provider->listenerCount());
    }

    #[Test]
    public function aRepeatedBindingRunsOncePerRegistrationByDefault(): void
    {
        $provider = new ListenerProvider();
        $bridge = new ConfiguratorBridge($provider);
        $config = [
            'listeners' => [UserCreated::class => [['service' => SendWelcomeEmail::class], ['service' => SendWelcomeEmail::class]]],
            'subscribers' => [OrderSubscriber::class],
        ];
        $bindings = $bridge->registerFromConfig($config);

        self::assertSame($bindings, $bridge->registerFromConfig($config), 'Within 5.x a repeat is accepted (§32.3).');
        self::assertSame(2 * $bindings, $provider->listenerCount());
    }

    #[Group('fail-closed')]
    #[Test]
    public function aProviderThatFailsMidwayKeepsNothingFromTheCall(): void
    {
        $failing = new ProviderThatFills(room: 1);

        try {
            (new ConfiguratorBridge($failing))->registerFromConfig(['listeners' => [UserCreated::class => [
                ['service' => SendWelcomeEmail::class],
                ['service' => UserLifecycleHandler::class, 'method' => 'onCreated'],
            ]]]);
            self::fail('The provider failure was swallowed.');
        } catch (\RuntimeException $failure) {
            self::assertSame('provider full', $failure->getMessage());
        }

        self::assertSame(0, $failing->listenerCount());
    }

    #[Test]
    public function aFailedRepeatKeepsWhatAnEarlierCallRegistered(): void
    {
        $subscriber = new OrderSubscriber();
        $container = $this->createStub(ContainerInterface::class);
        $container->method('has')->willReturn(true);
        $container->method('get')->willReturn($subscriber);
        $provider = new ProviderThatFills(room: 10);
        $bridge = new ConfiguratorBridge($provider, $container);
        $bindings = $bridge->registerFromConfig(['subscribers' => [OrderSubscriber::class]]);
        $provider->room = 1;

        try {
            $bridge->registerFromConfig(['subscribers' => [OrderSubscriber::class]]);
            self::fail('The provider failure was swallowed.');
        } catch (\RuntimeException $failure) {
            self::assertSame('provider full', $failure->getMessage());
        }

        self::assertSame($bindings, $provider->listenerCount());
    }
}
