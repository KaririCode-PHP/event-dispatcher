<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Unit\Provider;

use KaririCode\EventDispatcher\Core\ListenerProvider;
use KaririCode\EventDispatcher\Exception\InvalidListenerException;
use KaririCode\EventDispatcher\Provider\CachedProvider;
use KaririCode\EventDispatcher\Tests\Fixtures\GenericEvent;
use KaririCode\EventDispatcher\Tests\Fixtures\UserCreated;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\ListenerProviderInterface;

final class CachedProviderTest extends TestCase
{
    public function testCachesListenerResolution(): void
    {
        $inner = new ListenerProvider();
        $callCount = 0;
        $inner->listen(GenericEvent::class, static function () use (&$callCount): void {
            ++$callCount;
        });

        $cached = new CachedProvider($inner);

        // First call — populates cache
        $listeners1 = iterator_to_array($cached->getListenersForEvent(new GenericEvent()));
        // Second call — from cache
        $listeners2 = iterator_to_array($cached->getListenersForEvent(new GenericEvent()));

        self::assertCount(1, $listeners1);
        self::assertCount(1, $listeners2);
        // Both should return the same callable reference
        self::assertSame($listeners1[0], $listeners2[0]);
    }

    public function testWarmUpPrePopulatesCache(): void
    {
        $inner = new ListenerProvider();
        $inner->listen(GenericEvent::class, static function (): void {
        });
        $inner->listen(UserCreated::class, static function (): void {
        });

        $cached = new CachedProvider($inner);
        $cached->warmUp([new GenericEvent(), new UserCreated(1, 'a@b.com')]);

        // Cache should be populated — clear inner to prove cache works
        $inner->clear();

        $listeners = iterator_to_array($cached->getListenersForEvent(new GenericEvent()));
        self::assertCount(1, $listeners);
    }

    public function testInvalidateSpecificEvent(): void
    {
        $inner = new ListenerProvider();
        $inner->listen(GenericEvent::class, static function (): void {
        });

        $cached = new CachedProvider($inner);
        iterator_to_array($cached->getListenersForEvent(new GenericEvent()));

        $cached->invalidate(GenericEvent::class);

        // After invalidation, will re-query inner
        $listeners = iterator_to_array($cached->getListenersForEvent(new GenericEvent()));
        self::assertCount(1, $listeners);
    }

    public function testInvalidateAll(): void
    {
        $inner = new ListenerProvider();
        $inner->listen(GenericEvent::class, static function (): void {
        });

        $cached = new CachedProvider($inner);
        iterator_to_array($cached->getListenersForEvent(new GenericEvent()));

        $cached->invalidate();
        $inner->clear();

        // Cache was cleared and inner is empty — should yield nothing
        $listeners = iterator_to_array($cached->getListenersForEvent(new GenericEvent()));
        self::assertEmpty($listeners);
    }

    public function testFreezePreventsCacheInvalidation(): void
    {
        $inner = new ListenerProvider();
        $inner->listen(GenericEvent::class, static function (): void {
        });

        $cached = new CachedProvider($inner);
        iterator_to_array($cached->getListenersForEvent(new GenericEvent()));

        $cached->freeze();
        $cached->invalidate(GenericEvent::class);

        // Freeze should have prevented invalidation — cache still exists
        $inner->clear();
        $listeners = iterator_to_array($cached->getListenersForEvent(new GenericEvent()));
        self::assertCount(1, $listeners);
    }

    public function testFrozenProviderDoesNotCacheNewEventTypes(): void
    {
        $inner = new ListenerProvider();
        $inner->listen(GenericEvent::class, static function (): void {
        });
        $inner->listen(UserCreated::class, static function (): void {
        });

        $cached = new CachedProvider($inner);

        // Warm only GenericEvent
        $cached->warmUp([new GenericEvent()]);
        $cached->freeze();

        // UserCreated was not warmed — delegates to inner but should NOT cache
        $listeners = iterator_to_array($cached->getListenersForEvent(new UserCreated(1, 'a@b.com')));
        self::assertCount(1, $listeners);

        // Remove from inner — if it was cached this would still return 1
        $inner->clear(UserCreated::class);
        $listeners = iterator_to_array($cached->getListenersForEvent(new UserCreated(2, 'b@c.com')));
        self::assertEmpty($listeners);
    }

    public function testNonCallableFromInnerProviderFailsFast(): void
    {
        $provider = new CachedProvider(new class () implements ListenerProviderInterface {
            public function getListenersForEvent(object $event): iterable
            {
                yield 'not_a_function_' . bin2hex(random_bytes(4));
            }
        });

        $this->expectException(InvalidListenerException::class);
        $this->expectExceptionCode(InvalidListenerException::NOT_CALLABLE);

        iterator_to_array($provider->getListenersForEvent(new GenericEvent()));
    }

    public function testWarmUpDoesNotRecollectCachedClasses(): void
    {
        $calls = 0;
        $inner = new class ($calls) implements ListenerProviderInterface {
            public function __construct(private int &$calls)
            {
            }

            public function getListenersForEvent(object $event): iterable
            {
                ++$this->calls;

                return [static function (): void {
                }];
            }
        };
        $cached = new CachedProvider($inner);

        $cached->warmUp([new GenericEvent()]);
        $cached->warmUp([new GenericEvent()]);
        $cached->getListenersForEvent(new GenericEvent());

        self::assertSame(1, $calls);
    }
}
