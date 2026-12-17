<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Unit\Core\Async;

use KaririCode\EventDispatcher\Core\Async\AsyncDispatcher;
use KaririCode\EventDispatcher\Core\ListenerProvider;
use KaririCode\EventDispatcher\Exception\EdCode;
use KaririCode\EventDispatcher\Exception\InvalidListenerException;
use KaririCode\EventDispatcher\Tests\Fixture\GenericEvent;
use KaririCode\EventDispatcher\Tests\Fixture\StoppableGenericEvent;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\EventDispatcher\ListenerProviderInterface;

final class AsyncDispatcherTest extends TestCase
{
    private ListenerProvider $provider;
    private AsyncDispatcher $dispatcher;

    protected function setUp(): void
    {
        $this->provider = new ListenerProvider();
        $this->dispatcher = new AsyncDispatcher($this->provider);
    }

    #[Test]
    public function dispatchInvokesAllListeners(): void
    {
        $order = [];

        $this->provider->listen(GenericEvent::class, static function (GenericEvent $e) use (&$order): void {
            $order[] = 'a';
            $e->handled = true;
        });

        $this->provider->listen(GenericEvent::class, static function () use (&$order): void {
            $order[] = 'b';
        });

        $event = new GenericEvent();
        $returned = $this->dispatcher->dispatch($event);

        self::assertSame($event, $returned);
        self::assertTrue($event->handled);
        self::assertCount(2, $order);
    }

    #[Test]
    public function dispatchRespectsStoppableEvent(): void
    {
        $this->provider->listen(StoppableGenericEvent::class, static function (StoppableGenericEvent $e): void {
            ++$e->handlerCount;
            $e->stop();
        }, 100);

        $this->provider->listen(StoppableGenericEvent::class, static function (StoppableGenericEvent $e): void {
            ++$e->handlerCount;
        }, 0);

        $event = new StoppableGenericEvent();
        $this->dispatcher->dispatch($event);

        self::assertSame(1, $event->handlerCount);
    }

    #[Test]
    public function dispatchWithResultTracksOutcomes(): void
    {
        $this->provider->listen(GenericEvent::class, static function (GenericEvent $e): void {
            $e->handled = true;
        });

        $result = $this->dispatcher->dispatchWithResult(new GenericEvent());

        self::assertSame(1, $result->listenersInvoked);
        self::assertTrue($result->listenerResults[0]->succeeded);
        self::assertGreaterThan(0.0, $result->durationMs);
    }

    #[Test]
    public function dispatchWithResultCapturesErrors(): void
    {
        $this->provider->listen(GenericEvent::class, static function (): void {
            throw new \RuntimeException('async fail');
        });

        $result = $this->dispatcher->dispatchWithResult(new GenericEvent());

        self::assertSame(1, $result->listenersInvoked);
        self::assertFalse($result->listenerResults[0]->succeeded);
        self::assertInstanceOf(\RuntimeException::class, $result->listenerResults[0]->error);
    }

    #[Test]
    public function dispatchWithNoListeners(): void
    {
        $event = new GenericEvent();
        $returned = $this->dispatcher->dispatch($event);

        self::assertSame($event, $returned);
        self::assertFalse($event->handled);
    }

    #[Test]
    public function suspendedListenersAreInterleaved(): void
    {
        $trace = [];
        $this->provider->listen(GenericEvent::class, static function () use (&$trace): void {
            $trace[] = 'a1';
            \Fiber::suspend();
            $trace[] = 'a2';
        });
        $this->provider->listen(GenericEvent::class, static function () use (&$trace): void {
            $trace[] = 'b1';
        });

        $this->dispatcher->dispatch(new GenericEvent());

        self::assertSame(['a1', 'b1', 'a2'], $trace);
    }

    #[Test]
    public function exceptionBeforeSuspensionPropagatesAndStopsFurtherListeners(): void
    {
        $started = [];
        $this->provider->listen(GenericEvent::class, static function () use (&$started): never {
            $started[] = 'a';
            throw new \DomainException('start failure');
        });
        $this->provider->listen(GenericEvent::class, static function () use (&$started): void {
            $started[] = 'b';
        });

        try {
            $this->dispatcher->dispatch(new GenericEvent());
            self::fail('Expected the listener exception to propagate');
        } catch (\DomainException $e) {
            self::assertSame('start failure', $e->getMessage());
        }

        self::assertSame(['a'], $started);
    }

    /**
     * Regression (4.0.x): a throwable raised after a suspension was
     * collected into a local array and silently discarded.
     */
    #[Test]
    public function exceptionAfterSuspensionPropagates(): void
    {
        $this->provider->listen(GenericEvent::class, static function (): never {
            \Fiber::suspend();
            throw new \DomainException('resume failure');
        });

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('resume failure');

        $this->dispatcher->dispatch(new GenericEvent());
    }

    #[Test]
    public function suspendedListenersAreReleasedWhenAnotherFails(): void
    {
        $log = [];
        $this->provider->listen(GenericEvent::class, static function () use (&$log): void {
            try {
                \Fiber::suspend();
                $log[] = 'resumed';
            } finally {
                $log[] = 'released';
            }
        });
        $this->provider->listen(GenericEvent::class, static function (): never {
            throw new \DomainException('boom');
        });

        try {
            $this->dispatcher->dispatch(new GenericEvent());
        } catch (\DomainException) {
        }
        gc_collect_cycles();

        self::assertSame(['released'], $log);
    }

    /**
     * PSR-14 demands strictly sequential listeners; interleaving is not
     * that, so the class must not claim the interface.
     */
    #[Test]
    public function isNotAPsr14Dispatcher(): void
    {
        self::assertNotInstanceOf(EventDispatcherInterface::class, $this->dispatcher);
    }

    #[Test]
    public function listenerSuspendingSeveralTimesRunsToCompletion(): void
    {
        $steps = [];
        $this->provider->listen(GenericEvent::class, static function () use (&$steps): void {
            for ($i = 1; $i <= 3; ++$i) {
                $steps[] = $i;
                \Fiber::suspend();
            }
            $steps[] = 'done';
        });

        $this->dispatcher->dispatch(new GenericEvent());

        self::assertSame([1, 2, 3, 'done'], $steps);
    }

    #[Test]
    public function dispatchWithResultDrivesSuspendingListener(): void
    {
        $this->provider->listen(GenericEvent::class, static function (GenericEvent $e): void {
            \Fiber::suspend();
            $e->handled = true;
        });
        $event = new GenericEvent();

        $result = $this->dispatcher->dispatchWithResult($event);

        self::assertTrue($event->handled);
        self::assertTrue($result->listenerResults[0]->succeeded);
    }

    #[Test]
    public function dispatchWithResultReportsStoppedPropagation(): void
    {
        $this->provider->listen(StoppableGenericEvent::class, static function (StoppableGenericEvent $e): void {
            ++$e->handlerCount;
            $e->stop();
        }, 10);
        $this->provider->listen(StoppableGenericEvent::class, static function (StoppableGenericEvent $e): void {
            ++$e->handlerCount;
        });
        $event = new StoppableGenericEvent();

        $result = $this->dispatcher->dispatchWithResult($event);

        self::assertTrue($result->propagationStopped);
        self::assertSame(1, $result->listenersInvoked);
        self::assertSame(1, $event->handlerCount);
    }

    #[Test]
    public function nonCallableFromProviderFailsFast(): void
    {
        $dispatcher = new AsyncDispatcher(new class implements ListenerProviderInterface {
            public function getListenersForEvent(object $event): iterable
            {
                yield 'not_a_function_' . bin2hex(random_bytes(4));
            }
        });

        $this->expectException(InvalidListenerException::class);
        $this->expectExceptionCode(EdCode::ListenerNotCallable->value);

        $dispatcher->dispatch(new GenericEvent());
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
            public function __construct(private readonly array $listeners, private int &$pulled) {}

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

    #[Test]
    public function stopsPullingListenersOnceStopped(): void
    {
        foreach (['dispatch', 'dispatchWithResult'] as $method) {
            $pulled = 0;
            $dispatcher = new AsyncDispatcher($this->countingProvider($this->stopThenTwoMore(), $pulled));

            $dispatcher->{$method}(new StoppableGenericEvent());

            self::assertSame(2, $pulled, $method);
        }
    }

    #[Test]
    public function dispatchResultReportsNotStoppedAndPlausibleDurations(): void
    {
        $this->provider->listen(GenericEvent::class, static function (): void {});
        $this->provider->listen(GenericEvent::class, static function (): never {
            throw new \RuntimeException('x');
        });

        $result = $this->dispatcher->dispatchWithResult(new GenericEvent());

        self::assertFalse($result->propagationStopped);
        foreach ([$result->durationMs, $result->listenerResults[0]->durationMs, $result->listenerResults[1]->durationMs] as $ms) {
            self::assertGreaterThanOrEqual(0.0, $ms);
            self::assertLessThan(60_000.0, $ms);
        }
    }
}
