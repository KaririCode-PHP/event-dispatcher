<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Provider;

use KaririCode\EventDispatcher\Exception\InvalidListenerException;
use Psr\EventDispatcher\ListenerProviderInterface;

/**
 * Memoising decorator for any PSR-14 listener provider.
 *
 * Caches the resolved listener list per event class, which pays off in
 * long-running workers (Swoole, RoadRunner, FrankenPHP worker mode)
 * where the same event classes are dispatched millions of times.
 *
 * Correct only for inner providers whose result depends solely on the
 * event class — true for every provider in this package. After changing
 * registrations on the inner provider call invalidate(); once freeze()
 * is called the cache is read-only: known classes are served from the
 * cache, unknown classes are resolved on each dispatch without being
 * stored (bounded memory when anonymous classes are dispatched), and
 * invalidate() becomes a no-op.
 *
 * ARFA 1.3 P3 (Adaptive Context Awareness): tuned for persistent
 * runtimes. Spec V4.0 Type Taxonomy: Entity.
 *
 * @see https://www.php-fig.org/psr/psr-14/#listener-provider
 *
 * @package KaririCode\EventDispatcher\Provider
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @license MIT
 * @since   4.0.0
 */
final class CachedProvider implements ListenerProviderInterface
{
    /** @var array<string, list<callable>> */
    private array $cache = [];

    private bool $frozen = false;

    public function __construct(
        private readonly ListenerProviderInterface $inner,
    ) {
    }

    /**
     * @return iterable<int, callable>
     */
    public function getListenersForEvent(object $event): iterable
    {
        $key = $event::class;

        if (isset($this->cache[$key])) {
            return $this->cache[$key];
        }

        $listeners = $this->collect($event);

        if (!$this->frozen) {
            $this->cache[$key] = $listeners;
        }

        return $listeners;
    }

    /**
     * Pre-resolves listeners for the given sample events.
     *
     * @param list<object> $events one instance per event class to warm up
     */
    public function warmUp(array $events): void
    {
        foreach ($events as $event) {
            $this->cache[$event::class] ??= $this->collect($event);
        }
    }

    /**
     * Makes the cache read-only (see class description).
     */
    public function freeze(): void
    {
        $this->frozen = true;
    }

    /**
     * Drops cached entries for one event class, or all of them.
     */
    public function invalidate(?string $eventClass = null): void
    {
        if ($this->frozen) {
            return;
        }

        if ($eventClass === null) {
            $this->cache = [];

            return;
        }

        unset($this->cache[$eventClass]);
    }

    /**
     * @return list<callable>
     */
    private function collect(object $event): array
    {
        $listeners = [];

        foreach ($this->inner->getListenersForEvent($event) as $listener) {
            if (!is_callable($listener)) {
                throw InvalidListenerException::notCallable($listener);
            }

            $listeners[] = $listener;
        }

        return $listeners;
    }
}
