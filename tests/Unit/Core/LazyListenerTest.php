<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Unit\Core;

use KaririCode\EventDispatcher\Core\LazyListener;
use KaririCode\EventDispatcher\Exception\EdCode;
use KaririCode\EventDispatcher\Exception\InvalidListenerException;
use KaririCode\EventDispatcher\Exception\ListenerResolutionException;
use KaririCode\EventDispatcher\Exception\ProviderException;
use KaririCode\EventDispatcher\Tests\Fixture\GenericEvent;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

final class LazyListenerTest extends TestCase
{
    #[Test]
    public function resolvesServiceOnInvocationAndCallsMethod(): void
    {
        $service = new class {
            public function handle(GenericEvent $event): void
            {
                $event->handled = true;
            }
        };
        $container = $this->createMock(ContainerInterface::class);
        $container->expects(self::once())->method('get')->with('svc')->willReturn($service);

        $listener = new LazyListener($container, 'svc', 'handle');
        $event = new GenericEvent();
        $listener($event);

        self::assertTrue($event->handled);
        self::assertSame('svc::handle', $listener->listenerName);
    }

    #[Group('fail-closed')]
    #[Test]
    public function containerFailureIsWrapped(): void
    {
        $container = $this->createMock(ContainerInterface::class);
        $container->method('get')->willThrowException(new \RuntimeException('not found'));

        $this->expectException(ListenerResolutionException::class);
        $this->expectExceptionCode(EdCode::ListenerResolutionFailed->value);

        (new LazyListener($container, 'svc'))(new GenericEvent());
    }

    #[Group('fail-closed')]
    #[Test]
    public function missingMethodIsReported(): void
    {
        $container = $this->createMock(ContainerInterface::class);
        $container->method('get')->willReturn(new \stdClass());

        $this->expectException(InvalidListenerException::class);
        $this->expectExceptionCode(EdCode::InvalidListenerMethod->value);

        (new LazyListener($container, 'svc', 'handle'))(new GenericEvent());
    }
}
