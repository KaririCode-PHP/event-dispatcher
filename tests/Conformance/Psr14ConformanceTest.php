<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Conformance;

use KaririCode\EventDispatcher\Core\Event;
use KaririCode\EventDispatcher\Core\EventDispatcher;
use KaririCode\EventDispatcher\Core\ListenerProvider;
use KaririCode\EventDispatcher\Provider\AggregateProvider;
use KaririCode\EventDispatcher\Provider\CachedProvider;
use KaririCode\EventDispatcher\Provider\ContainerProvider;
use KaririCode\EventDispatcher\Provider\WildcardProvider;
use KaririCode\EventDispatcher\Tests\Fixture\DomainEvent;
use KaririCode\EventDispatcher\Tests\Fixture\PaymentReceived;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\EventDispatcher\ListenerProviderInterface;
use Psr\EventDispatcher\StoppableEventInterface;

/**
 * PSR-14 conformance tests verifying strict specification compliance.
 *
 * These tests validate that the dispatcher and provider implementations
 * satisfy every MUST/SHOULD/MAY in the PSR-14 specification:
 *   - §1: Any PHP object is a valid event
 *   - §2: dispatch() returns the same event object passed in
 *   - §3: StoppableEventInterface is respected
 *   - §4: Exceptions from listeners propagate to emitter
 *   - §5: Provider determines listeners for an event type
 */
final class Psr14ConformanceTest extends TestCase
{
    private ListenerProvider $provider;
    private EventDispatcher $dispatcher;

    protected function setUp(): void
    {
        $this->provider = new ListenerProvider();
        $this->dispatcher = new EventDispatcher($this->provider);
    }

    // ── §1: Any object is a valid event ──────────────────────────────────

    #[Test]
    public function dispatchAcceptsAnyObject(): void
    {
        $event = new \stdClass();
        $returned = $this->dispatcher->dispatch($event);

        self::assertSame($event, $returned);
    }

    #[Test]
    public function dispatchAcceptsAnonymousClass(): void
    {
        $event = new class {
            public bool $touched = false;
        };

        $eventClass = $event::class;
        $this->provider->listen($eventClass, static function (object $e): void {
            $e->touched = true;
        });

        $this->dispatcher->dispatch($event);
        self::assertTrue($event->touched);
    }

    // ── §2: dispatch() returns same event object ─────────────────────────

    #[Test]
    public function dispatchReturnsSameInstance(): void
    {
        $event = new \stdClass();
        self::assertSame($event, $this->dispatcher->dispatch($event));
    }

    #[Test]
    public function dispatchReturnsSameInstanceWithListeners(): void
    {
        $event = new \stdClass();
        $this->provider->listen(\stdClass::class, static function (): void {});

        self::assertSame($event, $this->dispatcher->dispatch($event));
    }

    // ── §3: StoppableEventInterface ──────────────────────────────────────

    #[Test]
    public function stoppableEventIsRespected(): void
    {
        $event = new class implements StoppableEventInterface {
            public int $count = 0;
            private bool $stopped = false;

            public function isPropagationStopped(): bool
            {
                return $this->stopped;
            }

            public function stop(): void
            {
                $this->stopped = true;
            }
        };

        $eventClass = $event::class;

        $this->provider->listen($eventClass, static function (object $e): void {
            ++$e->count;
            $e->stop();
        }, 100);

        $this->provider->listen($eventClass, static function (object $e): void {
            ++$e->count;
        }, 0);

        $this->dispatcher->dispatch($event);

        self::assertSame(1, $event->count);
    }

    #[Test]
    public function alreadyStoppedEventSkipsAllListeners(): void
    {
        $event = new class implements StoppableEventInterface {
            public bool $called = false;

            public function isPropagationStopped(): bool
            {
                return true; // Pre-stopped
            }
        };

        $eventClass = $event::class;
        $this->provider->listen($eventClass, static function (object $e): void {
            $e->called = true;
        });

        $this->dispatcher->dispatch($event);

        self::assertFalse($event->called);
    }

    // ── §4: Exceptions propagate ─────────────────────────────────────────

    #[Test]
    public function listenerExceptionPropagates(): void
    {
        $event = new \stdClass();
        $this->provider->listen(\stdClass::class, static function (): never {
            throw new \LogicException('listener error');
        });

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('listener error');

        $this->dispatcher->dispatch($event);
    }

    #[Group('fail-closed')]
    #[Test]
    public function exceptionPreventsSubsequentListeners(): void
    {
        $event = new class {
            public bool $secondCalled = false;
        };

        $eventClass = $event::class;

        $this->provider->listen($eventClass, static function (): never {
            throw new \RuntimeException('first fails');
        }, 100);

        $this->provider->listen($eventClass, static function (object $e): void {
            $e->secondCalled = true;
        }, 0);

        try {
            $this->dispatcher->dispatch($event);
        } catch (\RuntimeException) {
        }

        self::assertFalse($event->secondCalled);
    }

    // ── §5: Provider determines listeners ────────────────────────────────

    #[Test]
    public function noListenersReturnsEventUnmodified(): void
    {
        $event = new class {
            public bool $modified = false;
        };

        $this->dispatcher->dispatch($event);

        self::assertFalse($event->modified);
    }

    #[Test]
    public function multipleListenersAllExecute(): void
    {
        $event = new class {
            public int $count = 0;
        };

        $eventClass = $event::class;

        for ($i = 0; $i < 5; ++$i) {
            $this->provider->listen($eventClass, static function (object $e): void {
                ++$e->count;
            });
        }

        $this->dispatcher->dispatch($event);

        self::assertSame(5, $event->count);
    }

    // ── Interface compliance ─────────────────────────────────────────────

    #[Test]
    public function dispatcherImplementsInterface(): void
    {
        self::assertInstanceOf(EventDispatcherInterface::class, $this->dispatcher);
    }

    #[Test]
    public function providerImplementsInterface(): void
    {
        self::assertInstanceOf(ListenerProviderInterface::class, $this->provider);
    }

    /**
     * PSR-14 §Listener Provider: "Listener Providers MUST treat parent types
     * identically to the Event's own type when determining listener
     * applicability." Checked for every provider shipped by the package.
     *
     * @return iterable<string, array{\Closure(string, callable): ListenerProviderInterface}>
     */
    public static function providers(): iterable
    {
        yield 'ListenerProvider' => [static function (string $type, callable $listener): ListenerProviderInterface {
            $p = new ListenerProvider();
            $p->listen($type, $listener);

            return $p;
        }];
        yield 'ContainerProvider' => [static function (string $type, callable $listener): ListenerProviderInterface {
            $container = new class ($listener) implements ContainerInterface {
                public function __construct(private readonly mixed $listener) {}

                public function get(string $id): mixed
                {
                    return $this->listener;
                }

                public function has(string $id): bool
                {
                    return true;
                }
            };
            $p = new ContainerProvider($container);
            $p->listen($type, 'listener');

            return $p;
        }];
        yield 'WildcardProvider' => [static function (string $type, callable $listener): ListenerProviderInterface {
            $p = new WildcardProvider();
            $p->listen($type . '*', $listener);

            return $p;
        }];
        yield 'Cached(Aggregate(ListenerProvider))' => [static function (string $type, callable $listener): ListenerProviderInterface {
            $p = new ListenerProvider();
            $p->listen($type, $listener);

            return new CachedProvider(new AggregateProvider($p));
        }];
    }

    /**
     * @param \Closure(string, callable): ListenerProviderInterface $factory
     */
    #[DataProvider('providers')]
    #[Test]
    public function providersTreatParentTypesIdentically(\Closure $factory): void
    {
        foreach ([Event::class, DomainEvent::class] as $parentType) {
            $calls = 0;
            $provider = $factory($parentType, static function () use (&$calls): void {
                ++$calls;
            });

            (new EventDispatcher($provider))->dispatch(new PaymentReceived('pay-1'));

            self::assertSame(1, $calls, "listener for {$parentType} must receive PaymentReceived");
        }
    }
}
