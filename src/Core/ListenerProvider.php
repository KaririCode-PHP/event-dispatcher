<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Core;

use KaririCode\EventDispatcher\Contract\ListenerProvider as ListenerProviderContract;

/**
 * Priority-sorted, type-aware listener registry.
 *
 * Listeners are registered per type name and yielded in descending
 * priority order; equal priorities keep FIFO registration order. A
 * listener registered for a parent class or an interface receives every
 * event of a matching subtype, as PSR-14 requires.
 *
 * Registration is not synchronised: register during bootstrap, then
 * dispatch. Long-running workers that register at runtime should wrap
 * a warmed-up instance in CachedProvider and call invalidate() after
 * each change.
 *
 * ARFA 1.3 P4 (Protocol Agnosticism). Spec V4.0 Type Taxonomy: Entity
 * (mutable registry behind explicit methods).
 *
 * @see https://www.php-fig.org/psr/psr-14/#listener-provider
 *
 * @package KaririCode\EventDispatcher\Core
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @license MIT
 * @since   4.0.0
 */
final class ListenerProvider implements ListenerProviderContract
{
    /** @var array<string, list<array{callable, int, int}>> type → [listener, priority, sequence] */
    private array $listeners = [];

    private int $sequence = 0;

    public function __construct(
        private readonly EventTypeResolver $typeResolver = new EventTypeResolver(),
    ) {
    }

    // ── PSR-14 ───────────────────────────────────────────────────────────

    /**
     * Returns the listeners for the event's class, parents and interfaces,
     * highest priority first.
     *
     * @return iterable<int, callable>
     */
    public function getListenersForEvent(object $event): iterable
    {
        $candidates = [];

        foreach ($this->typeResolver->resolve($event) as $type) {
            foreach ($this->listeners[$type] ?? [] as $entry) {
                $candidates[] = $entry;
            }
        }

        usort(
            $candidates,
            static fn (array $a, array $b): int => [$b[1], $a[2]] <=> [$a[1], $b[2]],
        );

        foreach ($candidates as [$listener]) {
            yield $listener;
        }
    }

    // ── Registration ─────────────────────────────────────────────────────

    public function listen(string $eventName, callable $listener, int $priority = 0): void
    {
        $this->listeners[$eventName][] = [$listener, $priority, $this->sequence++];
    }

    public function remove(string $eventName, callable $listener): bool
    {
        if (!isset($this->listeners[$eventName])) {
            return false;
        }

        $before = count($this->listeners[$eventName]);
        $remaining = array_values(array_filter(
            $this->listeners[$eventName],
            static fn (array $entry): bool => $entry[0] !== $listener,
        ));

        if ($remaining === []) {
            unset($this->listeners[$eventName]);
        } else {
            $this->listeners[$eventName] = $remaining;
        }

        return count($remaining) < $before;
    }

    public function listenerCount(?string $eventName = null): int
    {
        if ($eventName !== null) {
            return count($this->listeners[$eventName] ?? []);
        }

        return array_sum(array_map(count(...), $this->listeners));
    }

    public function clear(?string $eventName = null): void
    {
        if ($eventName !== null) {
            unset($this->listeners[$eventName]);

            return;
        }

        $this->listeners = [];
        $this->sequence = 0;
    }
}
