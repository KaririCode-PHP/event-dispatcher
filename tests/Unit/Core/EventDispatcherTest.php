<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Unit\Core;

use KaririCode\EventDispatcher\Contract\ListenerMiddleware;
use KaririCode\EventDispatcher\Core\EventDispatcher;
use KaririCode\EventDispatcher\Core\ListenerProvider;
use KaririCode\EventDispatcher\Exception\InvalidListenerException;
use KaririCode\EventDispatcher\Exception\ProviderException;
use KaririCode\EventDispatcher\Provider\AggregateProvider;
use KaririCode\EventDispatcher\Provider\CachedProvider;
use KaririCode\EventDispatcher\Provider\WildcardProvider;
use KaririCode\EventDispatcher\Tests\Fixtures\GenericEvent;
use KaririCode\EventDispatcher\Tests\Fixtures\OrderPlaced;
use KaririCode\EventDispatcher\Tests\Fixtures\OrderSubscriber;
use KaririCode\EventDispatcher\Tests\Fixtures\StoppableGenericEvent;
use KaririCode\EventDispatcher\Tests\Fixtures\UserCreated;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\ListenerProviderInterface;

final class EventDispatcherTest extends TestCase
{
    private ListenerProvider $provider;
    private EventDispatcher $dispatcher;

    protected function setUp(): void
    {
        $this->provider = new ListenerProvider();
        $this->dispatcher = new EventDispatcher($this->provider);
    }

    // ── PSR-14 Compliance ────────────────────────────────────────────────

    public function testDispatchReturnsTheSameEventObject(): void
    {
        $event = new GenericEvent();
        $result = $this->dispatcher->dispatch($event);

        self::assertSame($event, $result);
    }

    public function testDispatchInvokesRegisteredListeners(): void
    {
        $event = new GenericEvent();

        $this->provider->listen(GenericEvent::class, static function (GenericEvent $e): void {
            $e->handled = true;
        });

        $this->dispatcher->dispatch($event);

        self::assertTrue($event->handled);
    }

    public function testPropagationStopsWhenEventSignals(): void
    {
        $event = new StoppableGenericEvent();

        $this->provider->listen(StoppableGenericEvent::class, static function (StoppableGenericEvent $e): void {
            ++$e->handlerCount;
            $e->stop();
        }, 100);

        $this->provider->listen(StoppableGenericEvent::class, static function (StoppableGenericEvent $e): void {
            ++$e->handlerCount;
        }, 0);

        $this->dispatcher->dispatch($event);

        self::assertSame(1, $event->handlerCount);
    }

    public function testListenerExceptionPropagatesPerPsr14(): void
    {
        $this->provider->listen(GenericEvent::class, static function (): void {
            throw new \RuntimeException('boom');
        });

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('boom');

        $this->dispatcher->dispatch(new GenericEvent());
    }

    // ── Extended: listen() convenience ───────────────────────────────────

    public function testListenRegistersViaProvider(): void
    {
        $called = false;
        $this->dispatcher->listen(GenericEvent::class, static function () use (&$called): void {
            $called = true;
        });

        $this->dispatcher->dispatch(new GenericEvent());
        self::assertTrue($called);
    }

    // ── Extended: subscribe() ────────────────────────────────────────────

    public function testSubscriberRegistersMultipleEvents(): void
    {
        $subscriber = new OrderSubscriber();
        $this->dispatcher->subscribe($subscriber);

        $this->dispatcher->dispatch(new OrderPlaced('ORD-1', 99.90));
        $this->dispatcher->dispatch(new UserCreated(1, 'a@b.com'));

        self::assertTrue($subscriber->placedHandled);
        self::assertTrue($subscriber->createdHandled);
    }

    // ── Extended: dispatchWithResult() ───────────────────────────────────

    public function testDispatchWithResultCapturesMetrics(): void
    {
        $this->provider->listen(GenericEvent::class, static function (GenericEvent $e): void {
            $e->handled = true;
        });

        $result = $this->dispatcher->dispatchWithResult(new GenericEvent());

        self::assertSame(1, $result->listenersInvoked);
        self::assertFalse($result->propagationStopped);
        self::assertGreaterThan(0.0, $result->durationMs);
        self::assertCount(1, $result->listenerResults);
        self::assertTrue($result->listenerResults[0]->succeeded);
    }

    public function testDispatchWithResultCatchesExceptions(): void
    {
        $this->provider->listen(GenericEvent::class, static function (): void {
            throw new \RuntimeException('fail');
        });

        $result = $this->dispatcher->dispatchWithResult(new GenericEvent());

        self::assertSame(1, $result->listenersInvoked);
        self::assertCount(1, $result->listenerResults);
        self::assertFalse($result->listenerResults[0]->succeeded);
        self::assertInstanceOf(\RuntimeException::class, $result->listenerResults[0]->error);
    }

    public function testDispatchWithResultRecordsPropagationStop(): void
    {
        $this->provider->listen(StoppableGenericEvent::class, static function (StoppableGenericEvent $e): void {
            $e->stop();
        }, 100);

        $this->provider->listen(StoppableGenericEvent::class, static function (): void {
        });

        $result = $this->dispatcher->dispatchWithResult(new StoppableGenericEvent());

        self::assertTrue($result->propagationStopped);
        self::assertSame(1, $result->listenersInvoked);
    }

    // ── Extended: dispatchUntil() ────────────────────────────────────────

    public function testDispatchUntilStopsOnCondition(): void
    {
        $order = [];

        $this->provider->listen(GenericEvent::class, static function (GenericEvent $e) use (&$order): void {
            $order[] = 'a';
            $e->handled = true;
        }, 100);

        $this->provider->listen(GenericEvent::class, static function () use (&$order): void {
            $order[] = 'b';
        }, 0);

        $event = new GenericEvent();
        $this->dispatcher->dispatchUntil($event, static fn (GenericEvent $e): bool => $e->handled);

        self::assertSame(['a'], $order);
    }

    // ── Middleware ───────────────────────────────────────────────────────

    public function testMiddlewareWrapsListenerInvocation(): void
    {
        $log = [];

        $middleware = new class ($log) implements ListenerMiddleware {
            public function __construct(private array &$log)
            {
            }

            public function process(object $event, string $listener, \Closure $next): void
            {
                $this->log[] = 'before';
                $next($event);
                $this->log[] = 'after';
            }
        };

        $this->dispatcher->addMiddleware($middleware);
        $this->provider->listen(GenericEvent::class, static function () use (&$log): void {
            $log[] = 'listener';
        });

        $this->dispatcher->dispatch(new GenericEvent());

        self::assertSame(['before', 'listener', 'after'], $log);
    }

    public function testMultipleMiddlewareExecuteInOrder(): void
    {
        $log = [];

        $makeMiddleware = static function (string $name) use (&$log): ListenerMiddleware {
            return new class ($name, $log) implements ListenerMiddleware {
                public function __construct(private readonly string $name, private array &$log)
                {
                }

                public function process(object $event, string $listener, \Closure $next): void
                {
                    $this->log[] = "{$this->name}:before";
                    $next($event);
                    $this->log[] = "{$this->name}:after";
                }
            };
        };

        $this->dispatcher->addMiddleware($makeMiddleware('outer'));
        $this->dispatcher->addMiddleware($makeMiddleware('inner'));

        $this->provider->listen(GenericEvent::class, static function () use (&$log): void {
            $log[] = 'listener';
        });

        $this->dispatcher->dispatch(new GenericEvent());

        self::assertSame(['outer:before', 'inner:before', 'listener', 'inner:after', 'outer:after'], $log);
    }

    // ── Provider Access ──────────────────────────────────────────────────

    public function testProviderIsExposedAsReadonlyProperty(): void
    {
        self::assertSame($this->provider, $this->dispatcher->provider);
    }

    /**
     * Regression (4.0.x): the constructor required Contract\ListenerProvider,
     * so every other provider of the package raised a TypeError.
     */
    public function testComposesAnyPsr14Provider(): void
    {
        $exact = new ListenerProvider();
        $wildcard = new WildcardProvider();
        $hits = [];
        $exact->listen(GenericEvent::class, static function () use (&$hits): void {
            $hits[] = 'exact';
        });
        $wildcard->listen('KaririCode\\EventDispatcher\\Tests\\Fixtures\\*', static function () use (&$hits): void {
            $hits[] = 'wildcard';
        });

        $dispatcher = new EventDispatcher(new CachedProvider(new AggregateProvider($exact, $wildcard)));
        $dispatcher->dispatch(new GenericEvent());

        self::assertSame(['exact', 'wildcard'], $hits);
    }

    public function testListenOnNonRegistrableProviderFailsFast(): void
    {
        $dispatcher = new EventDispatcher(new CachedProvider(new ListenerProvider()));

        $this->expectException(ProviderException::class);
        $this->expectExceptionCode(ProviderException::REGISTRATION_NOT_SUPPORTED);

        $dispatcher->listen(GenericEvent::class, static function (): void {
        });
    }

    public function testSubscribeReturnsNumberOfRegisteredListeners(): void
    {
        self::assertSame(2, $this->dispatcher->subscribe(new OrderSubscriber()));
        self::assertSame(2, $this->provider->listenerCount());
    }

    /**
     * Regression (4.0.x): every closure resolved to the name "Closure", so
     * per-listener middleware (circuits, rate limits, metrics) merged them.
     */
    public function testDistinctClosuresReachMiddlewareWithDistinctNames(): void
    {
        $names = [];
        $this->dispatcher->addMiddleware(new class ($names) implements ListenerMiddleware {
            /** @param list<string> $names */
            public function __construct(private array &$names)
            {
            }

            public function process(object $event, string $listener, \Closure $next): void
            {
                $this->names[] = $listener;
                $next($event);
            }
        });
        $this->provider->listen(GenericEvent::class, static function (): void {
        });
        $this->provider->listen(GenericEvent::class, static function (): void {
        });

        $this->dispatcher->dispatch(new GenericEvent());

        self::assertCount(2, $names);
        self::assertNotSame($names[0], $names[1]);
        self::assertStringStartsWith('{closure:' . self::class . '::', $names[0]);
    }

    public function testNonCallableReturnedByProviderFailsFast(): void
    {
        $provider = new class () implements ListenerProviderInterface {
            public function getListenersForEvent(object $event): iterable
            {
                yield 'not_a_function_' . bin2hex(random_bytes(4));
            }
        };

        $this->expectException(InvalidListenerException::class);
        $this->expectExceptionCode(InvalidListenerException::NOT_CALLABLE);

        (new EventDispatcher($provider))->dispatch(new GenericEvent());
    }

    public function testListenerReturnValueIsIgnoredWithMiddleware(): void
    {
        $this->dispatcher->addMiddleware(new class () implements ListenerMiddleware {
            public function process(object $event, string $listener, \Closure $next): void
            {
                $next($event);
            }
        });
        $this->provider->listen(GenericEvent::class, static fn (GenericEvent $e): string => 'ignored');
        $event = new GenericEvent();

        self::assertSame($event, $this->dispatcher->dispatch($event));
    }

    public function testDispatchUntilRespectsStoppedPropagation(): void
    {
        $this->provider->listen(StoppableGenericEvent::class, static function (StoppableGenericEvent $e): void {
            ++$e->handlerCount;
            $e->stop();
        }, 10);
        $this->provider->listen(StoppableGenericEvent::class, static function (StoppableGenericEvent $e): void {
            ++$e->handlerCount;
        });
        $event = new StoppableGenericEvent();

        $this->dispatcher->dispatchUntil($event, static fn (): bool => false);

        self::assertSame(1, $event->handlerCount);
    }


    /**
     * Provider that counts how many listeners the dispatcher pulled from it.
     *
     * @param list<callable> $listeners
     */
    private function countingProvider(array $listeners, int &$pulled): ListenerProviderInterface
    {
        return new class ($listeners, $pulled) implements ListenerProviderInterface {
            /** @param list<callable> $listeners */
            public function __construct(private readonly array $listeners, private int &$pulled)
            {
            }

            public function getListenersForEvent(object $event): iterable
            {
                foreach ($this->listeners as $listener) {
                    ++$this->pulled;
                    yield $listener;
                }
            }
        };
    }

    /**
     * @return list<callable>
     */
    private function stopThenTwoMore(): array
    {
        return [
            static function (StoppableGenericEvent $e): void {
                $e->stop();
            },
            static function (StoppableGenericEvent $e): void {
                ++$e->handlerCount;
            },
            static function (StoppableGenericEvent $e): void {
                ++$e->handlerCount;
            },
        ];
    }

    /**
     * Once propagation is stopped the dispatcher must stop consuming the
     * provider, so lazy providers do not resolve services for nothing.
     */
    public function testStopsPullingListenersOnceStopped(): void
    {
        foreach (['dispatch', 'dispatchWithResult', 'dispatchUntil'] as $method) {
            $pulled = 0;
            $dispatcher = new EventDispatcher($this->countingProvider($this->stopThenTwoMore(), $pulled));
            $event = new StoppableGenericEvent();

            $method === 'dispatchUntil'
                ? $dispatcher->dispatchUntil($event, static fn (): bool => false)
                : $dispatcher->{$method}($event);

            self::assertSame(2, $pulled, $method);
            self::assertSame(0, $event->handlerCount, $method);
        }
    }

    public function testDispatchResultDurationsArePlausible(): void
    {
        $this->provider->listen(GenericEvent::class, static function (): void {
        });

        $result = $this->dispatcher->dispatchWithResult(new GenericEvent());

        foreach ([$result->durationMs, $result->listenerResults[0]->durationMs] as $ms) {
            self::assertGreaterThanOrEqual(0.0, $ms);
            self::assertLessThan(60_000.0, $ms);
        }
        self::assertFalse($result->propagationStopped);
    }

    public function testFailedListenerDurationIsPlausible(): void
    {
        $this->provider->listen(GenericEvent::class, static function (): never {
            throw new \RuntimeException('x');
        });

        $ms = $this->dispatcher->dispatchWithResult(new GenericEvent())->listenerResults[0]->durationMs;

        self::assertGreaterThanOrEqual(0.0, $ms);
        self::assertLessThan(60_000.0, $ms);
    }

    public function testDefaultPriorityIsZero(): void
    {
        $order = [];
        $this->dispatcher->listen(GenericEvent::class, static function () use (&$order): void {
            $order[] = 'explicit-0-first';
        }, 0);
        $this->dispatcher->listen(GenericEvent::class, static function () use (&$order): void {
            $order[] = 'default';
        });
        $this->dispatcher->listen(GenericEvent::class, static function () use (&$order): void {
            $order[] = 'explicit-0-last';
        }, 0);

        $this->dispatcher->dispatch(new GenericEvent());

        self::assertSame(['explicit-0-first', 'default', 'explicit-0-last'], $order);
    }
}
