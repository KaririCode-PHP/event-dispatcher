<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Unit\Core\Deferred;

use KaririCode\EventDispatcher\Core\EventDispatcher;
use KaririCode\EventDispatcher\Core\ListenerProvider;
use KaririCode\EventDispatcher\Core\Deferred\DeferredDispatcher;
use KaririCode\EventDispatcher\Tests\Fixture\GenericEvent;
use KaririCode\EventDispatcher\Tests\Fixture\UserCreated;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;

final class DeferredDispatcherTest extends TestCase
{
    private ListenerProvider $provider;
    private DeferredDispatcher $deferred;

    protected function setUp(): void
    {
        $this->provider = new ListenerProvider();
        $this->deferred = new DeferredDispatcher(new EventDispatcher($this->provider));
    }

    #[Test]
    public function deferBuffersWithoutInvokingListeners(): void
    {
        $called = false;
        $this->provider->listen(GenericEvent::class, static function () use (&$called): void {
            $called = true;
        });

        $this->deferred->defer(new GenericEvent());

        self::assertFalse($called);
        self::assertSame(1, $this->deferred->pendingCount());
    }

    #[Test]
    public function flushDispatchesBufferedEvents(): void
    {
        $this->provider->listen(GenericEvent::class, static function (GenericEvent $e): void {
            $e->handled = true;
        });
        $event = new GenericEvent();

        $this->deferred->defer($event);
        $dispatched = $this->deferred->flush();

        self::assertSame([$event], $dispatched);
        self::assertTrue($event->handled);
        self::assertSame(0, $this->deferred->pendingCount());
    }

    #[Test]
    public function flushDispatchesInFifoOrder(): void
    {
        $order = [];
        $this->provider->listen(UserCreated::class, static function (UserCreated $e) use (&$order): void {
            $order[] = $e->userId;
        });

        $this->deferred->defer(new UserCreated(1, 'a@b.com'));
        $this->deferred->defer(new UserCreated(2, 'c@d.com'));
        $this->deferred->defer(new UserCreated(3, 'e@f.com'));
        $this->deferred->flush();

        self::assertSame([1, 2, 3], $order);
    }

    #[Test]
    public function discardClearsBuffer(): void
    {
        $this->deferred->defer(new GenericEvent());
        $this->deferred->defer(new GenericEvent());

        self::assertSame(2, $this->deferred->discard());
        self::assertSame(0, $this->deferred->pendingCount());
    }

    #[Test]
    public function flushOnEmptyBufferReturnsEmptyList(): void
    {
        self::assertSame([], $this->deferred->flush());
    }

    /**
     * Regression (4.0.x): a failing event dropped every event queued after it.
     */
    #[Test]
    public function failedFlushRequeuesRemainingEvents(): void
    {
        $seen = [];
        $this->provider->listen(UserCreated::class, static function (UserCreated $e) use (&$seen): void {
            $seen[] = $e->userId;
            if ($e->userId === 2) {
                throw new \RuntimeException('listener failed');
            }
        });

        $this->deferred->defer(new UserCreated(1, 'a@b.com'));
        $this->deferred->defer(new UserCreated(2, 'c@d.com'));
        $this->deferred->defer(new UserCreated(3, 'e@f.com'));

        try {
            $this->deferred->flush();
            self::fail('Expected the listener exception to propagate');
        } catch (\RuntimeException $e) {
            self::assertSame('listener failed', $e->getMessage());
        }

        self::assertSame([1, 2], $seen);
        self::assertSame(1, $this->deferred->pendingCount(), 'event 3 must survive, event 2 is not retried');

        $this->deferred->flush();
        self::assertSame([1, 2, 3], $seen);
    }

    #[Test]
    public function eventsDeferredDuringFlushWaitForNextFlush(): void
    {
        $deferred = $this->deferred;
        $handled = [];
        $this->provider->listen(UserCreated::class, static function (UserCreated $e) use ($deferred, &$handled): void {
            $handled[] = $e->userId;
            if ($e->userId === 1) {
                $deferred->defer(new UserCreated(99, 'follow-up@x.com'));
            }
        });

        $deferred->defer(new UserCreated(1, 'a@b.com'));
        $deferred->flush();

        self::assertSame([1], $handled);
        self::assertSame(1, $deferred->pendingCount());

        $deferred->flush();
        self::assertSame([1, 99], $handled);
    }

    /**
     * Deferral returns before listeners run, which PSR-14 forbids for an
     * EventDispatcherInterface; the class therefore does not claim it.
     */
    #[Test]
    public function isNotAPsr14Dispatcher(): void
    {
        self::assertNotInstanceOf(EventDispatcherInterface::class, $this->deferred);
    }

    #[Test]
    public function everyRemainingEventIsRequeuedInOrder(): void
    {
        $seen = [];
        $this->provider->listen(UserCreated::class, static function (UserCreated $e) use (&$seen): void {
            $seen[] = $e->userId;
            if ($e->userId === 2 && count($seen) === 2) {
                throw new \RuntimeException('once');
            }
        });
        foreach ([1, 2, 3, 4] as $id) {
            $this->deferred->defer(new UserCreated($id, "u{$id}@x.y"));
        }

        try {
            $this->deferred->flush();
        } catch (\RuntimeException) {
        }

        self::assertSame(2, $this->deferred->pendingCount());
        self::assertCount(2, $this->deferred->flush());
        self::assertSame([1, 2, 3, 4], $seen);
    }

    #[Test]
    public function flushReturnsEveryDispatchedEvent(): void
    {
        $events = [new GenericEvent(), new GenericEvent(), new GenericEvent()];
        foreach ($events as $event) {
            $this->deferred->defer($event);
        }

        self::assertSame($events, $this->deferred->flush());
    }
}
