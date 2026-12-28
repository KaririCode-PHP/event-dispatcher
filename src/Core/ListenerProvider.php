<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Core;

use KaririCode\EventDispatcher\Contract\ListenerProvider as ListenerProviderContract;

/**
 * Registry of listeners by event type, returned by descending priority and
 * matched against the event's parents and interfaces, as PSR-14 requires.
 *
 * Equal priorities keep their registration order.
 *
 * Preconditions: listeners are callables registered by type name.
 *
 * Thread-safety: registration is not synchronised: register at bootstrap,
 * then dispatch. Workers that register at runtime wrap a warmed-up instance
 * in CachedProvider and call invalidate() after each change.
 *
 * Side effects: listen() stores the listener.
 *
 * Example:
 *
 * ```php
 * use KaririCode\EventDispatcher\Core\ListenerProvider;
 * use KaririCode\EventDispatcher\Enum\ListenerPriority;
 *
 * final class OrderPlaced
 * {
 *     public function __construct(public string $orderId) {}
 * }
 *
 * $notify = static fn (OrderPlaced $event) => null;
 * $reserve = static fn (OrderPlaced $event) => null;
 * $provider = new ListenerProvider();
 * $provider->listen(OrderPlaced::class, $notify);
 * $provider->listen(OrderPlaced::class, $reserve, ListenerPriority::High->weight());
 *
 * $ordered = iterator_to_array($provider->getListenersForEvent(new OrderPlaced('A-1001')), false);
 *
 * assert($ordered === [$reserve, $notify]);
 * ```
 *
 * References: ADR-001; SPEC-001; Spec V4.3.3 §5.3, §12. ARFA 1.3 P4: event
 * types are matched through the PHP type system only.
 *
 * @see https://www.php-fig.org/psr/psr-14/#listener-provider
 *
 * @api
 */
final class ListenerProvider implements ListenerProviderContract
{
    /** @var array<string, list<array{callable, int, int}>> type → [listener, priority, sequence] */
    private array $listeners = [];

    private int $sequence = 0;

    public function __construct(
        private readonly EventTypeResolver $typeResolver = new EventTypeResolver(),
    ) {}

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
            static fn(array $a, array $b): int => [$b[1], $a[2]] <=> [$a[1], $b[2]],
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
            static fn(array $entry): bool => $entry[0] !== $listener,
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
