<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Provider;

use KaririCode\EventDispatcher\Exception\InvalidListenerException;
use Psr\EventDispatcher\ListenerProviderInterface;

/**
 * Memoising decorator for a PSR-14 listener provider: resolves the
 * listeners of each event class once, for long-running workers that
 * dispatch the same classes many times.
 *
 * Correct only for inner providers whose answer depends on the event class
 * alone, as every provider of this package does. After freeze() the cache
 * is read-only: known classes come from it, unknown ones are resolved on
 * each dispatch without being stored, which bounds memory when anonymous
 * classes are dispatched.
 *
 * Preconditions: call invalidate() after changing the inner provider's
 * registrations; after freeze() invalidate() does nothing.
 *
 * Thread-safety: the cache is mutable; one instance per worker.
 *
 * Side effects: stores the listener list per event class.
 *
 * Example:
 *
 *     $cached = new CachedProvider($provider);
 *     $cached->warmUp([new UserCreated('warm-up')]);
 *     $cached->freeze();
 *
 * References: ADR-003; Spec V4.3.3 §12. ARFA 1.3 P4: any PSR-14 provider
 * can be decorated.
 *
 * @see https://www.php-fig.org/psr/psr-14/#listener-provider
 *
 * @api
 */
final class CachedProvider implements ListenerProviderInterface
{
    /** @var array<string, list<callable>> */
    private array $cache = [];

    private bool $frozen = false;

    public function __construct(
        private readonly ListenerProviderInterface $inner,
    ) {}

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
