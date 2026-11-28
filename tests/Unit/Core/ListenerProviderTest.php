<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Unit\Core;

use KaririCode\EventDispatcher\Core\ListenerProvider;
use KaririCode\EventDispatcher\Tests\Fixtures\DomainEvent;
use KaririCode\EventDispatcher\Tests\Fixtures\GenericEvent;
use KaririCode\EventDispatcher\Tests\Fixtures\PaymentReceived;
use KaririCode\EventDispatcher\Tests\Fixtures\UserCreated;
use PHPUnit\Framework\TestCase;

final class ListenerProviderTest extends TestCase
{
    private ListenerProvider $provider;

    protected function setUp(): void
    {
        $this->provider = new ListenerProvider();
    }

    public function testListenAndRetrieveForExactType(): void
    {
        $called = false;
        $this->provider->listen(UserCreated::class, static function () use (&$called): void {
            $called = true;
        });

        $event = new UserCreated(1, 'test@test.com');
        $listeners = iterator_to_array($this->provider->getListenersForEvent($event));

        self::assertCount(1, $listeners);
        $listeners[0]($event);
        self::assertTrue($called);
    }

    public function testPriorityOrdering(): void
    {
        $order = [];

        $this->provider->listen(UserCreated::class, static function () use (&$order): void {
            $order[] = 'low';
        }, -10);

        $this->provider->listen(UserCreated::class, static function () use (&$order): void {
            $order[] = 'high';
        }, 100);

        $this->provider->listen(UserCreated::class, static function () use (&$order): void {
            $order[] = 'normal';
        }, 0);

        $event = new UserCreated(1, 'a@b.com');
        foreach ($this->provider->getListenersForEvent($event) as $listener) {
            $listener($event);
        }

        self::assertSame(['high', 'normal', 'low'], $order);
    }

    public function testFifoForEqualPriority(): void
    {
        $order = [];

        $this->provider->listen(UserCreated::class, static function () use (&$order): void {
            $order[] = 'first';
        });

        $this->provider->listen(UserCreated::class, static function () use (&$order): void {
            $order[] = 'second';
        });

        $event = new UserCreated(1, 'a@b.com');
        foreach ($this->provider->getListenersForEvent($event) as $listener) {
            $listener($event);
        }

        self::assertSame(['first', 'second'], $order);
    }

    public function testPolymorphicDispatchViaInterface(): void
    {
        $called = false;
        $this->provider->listen(DomainEvent::class, static function () use (&$called): void {
            $called = true;
        });

        $event = new PaymentReceived('pay_123');
        $listeners = iterator_to_array($this->provider->getListenersForEvent($event));

        self::assertCount(1, $listeners);
        $listeners[0]($event);
        self::assertTrue($called);
    }

    public function testRemoveListener(): void
    {
        $listener = static function (): void {
        };
        $this->provider->listen(UserCreated::class, $listener);
        self::assertSame(1, $this->provider->listenerCount(UserCreated::class));

        $removed = $this->provider->remove(UserCreated::class, $listener);
        self::assertTrue($removed);
        self::assertSame(0, $this->provider->listenerCount(UserCreated::class));
    }

    public function testRemoveNonexistentReturnsFalse(): void
    {
        $removed = $this->provider->remove('NonExistent', static function (): void {
        });
        self::assertFalse($removed);
    }

    public function testListenerCount(): void
    {
        self::assertSame(0, $this->provider->listenerCount());

        $this->provider->listen(UserCreated::class, static function (): void {
        });
        $this->provider->listen(UserCreated::class, static function (): void {
        });
        $this->provider->listen(GenericEvent::class, static function (): void {
        });

        self::assertSame(2, $this->provider->listenerCount(UserCreated::class));
        self::assertSame(1, $this->provider->listenerCount(GenericEvent::class));
        self::assertSame(3, $this->provider->listenerCount());
    }

    public function testClearSpecificEvent(): void
    {
        $this->provider->listen(UserCreated::class, static function (): void {
        });
        $this->provider->listen(GenericEvent::class, static function (): void {
        });

        $this->provider->clear(UserCreated::class);

        self::assertSame(0, $this->provider->listenerCount(UserCreated::class));
        self::assertSame(1, $this->provider->listenerCount(GenericEvent::class));
    }

    public function testClearAll(): void
    {
        $this->provider->listen(UserCreated::class, static function (): void {
        });
        $this->provider->listen(GenericEvent::class, static function (): void {
        });

        $this->provider->clear();

        self::assertSame(0, $this->provider->listenerCount());
    }

    public function testNoListenersYieldsEmpty(): void
    {
        $event = new GenericEvent();
        $listeners = iterator_to_array($this->provider->getListenersForEvent($event));

        self::assertEmpty($listeners);
    }

    public function testRemoveKeepsTheOtherListenersOfTheEvent(): void
    {
        $provider = new ListenerProvider();
        $keep = static function (): void {
        };
        $drop = static function (): void {
        };
        $provider->listen(GenericEvent::class, $keep);
        $provider->listen(GenericEvent::class, $drop);

        self::assertTrue($provider->remove(GenericEvent::class, $drop));
        self::assertSame(1, $provider->listenerCount(GenericEvent::class));
        self::assertSame([$keep], iterator_to_array($provider->getListenersForEvent(new GenericEvent()), false));
    }

    public function testDefaultPriorityIsZero(): void
    {
        $provider = new ListenerProvider();
        $first = static function (): void {
        };
        $default = static function (): void {
        };
        $last = static function (): void {
        };
        $provider->listen(GenericEvent::class, $first, 0);
        $provider->listen(GenericEvent::class, $default);
        $provider->listen(GenericEvent::class, $last, 0);

        self::assertSame([$first, $default, $last], iterator_to_array($provider->getListenersForEvent(new GenericEvent()), false));
    }

    public function testFifoAmongEqualNonZeroPriorities(): void
    {
        $provider = new ListenerProvider();
        $low = [static function (): void {
        }, static function (): void {
        }, static function (): void {
        }];
        $high = [static function (): void {
        }, static function (): void {
        }, static function (): void {
        }];
        foreach ($low as $l) {
            $provider->listen(GenericEvent::class, $l);
        }
        foreach ($high as $h) {
            $provider->listen(GenericEvent::class, $h, 5);
        }

        self::assertSame([...$high, ...$low], iterator_to_array($provider->getListenersForEvent(new GenericEvent()), false));
    }

    public function testRemovingAnUnregisteredListenerReturnsFalse(): void
    {
        $provider = new ListenerProvider();
        $provider->listen(GenericEvent::class, static function (): void {
        });

        self::assertFalse($provider->remove(GenericEvent::class, static function (): void {
        }));
        self::assertSame(1, $provider->listenerCount(GenericEvent::class));
    }
}
