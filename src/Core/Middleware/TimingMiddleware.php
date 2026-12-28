<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Core\Middleware;

use KaririCode\EventDispatcher\Contract\ListenerMiddleware;
use KaririCode\EventDispatcher\Exception\MiddlewareException;
use KaririCode\EventDispatcher\ValueObject\ListenerTiming;

/**
 * Listener middleware that records the wall-clock duration of every
 * invocation, failed ones included, in a bounded ring buffer.
 *
 * Keeps the latest `capacity` measurements, so memory stays bounded in
 * long-running workers. Meant for tests, profiling and debugging; exported
 * metrics belong to ObservabilityBridge.
 *
 * Preconditions: capacity ≥ 1 (MiddlewareException ED_8130).
 *
 * Thread-safety: the buffer is mutable; one instance per worker.
 *
 * Side effects: stores one ListenerTiming per invocation, evicting the
 * oldest when full.
 *
 * Example:
 *
 * ```php
 * use KaririCode\EventDispatcher\Core\EventDispatcher;
 * use KaririCode\EventDispatcher\Core\ListenerProvider;
 * use KaririCode\EventDispatcher\Core\Middleware\TimingMiddleware;
 *
 * final class OrderPlaced
 * {
 *     public function __construct(public string $orderId) {}
 * }
 *
 * $timing = new TimingMiddleware(capacity: 100);
 * $provider = new ListenerProvider();
 * $dispatcher = new EventDispatcher($provider);
 * $dispatcher->addMiddleware($timing);
 * $dispatcher->listen(OrderPlaced::class, 'spl_object_id');
 * $dispatcher->dispatch(new OrderPlaced('A-1001'));
 *
 * assert($timing->measurements[0]->listenerName === 'spl_object_id');
 * assert($timing->totalDurationMs >= 0.0);
 * ```
 *
 * References: ADR-002; Spec V4.3.3 §11 (virtual properties instead of
 * getters), §12. ARFA 1.3 P5: listener durations are observable.
 *
 * @see https://www.php.net/manual/en/function.hrtime.php
 *
 * @api
 */
final class TimingMiddleware implements ListenerMiddleware
{
    /** @var list<ListenerTiming> chronological, oldest first */
    public array $measurements {
        get => [...array_slice($this->ring, $this->cursor), ...array_slice(array: $this->ring, offset: 0, length: $this->cursor)];
    }

    public float $totalDurationMs {
        get => array_sum(array_map(
            static fn(ListenerTiming $timing): float => $timing->durationMs,
            $this->ring,
        ));
    }

    /** @var array<int, ListenerTiming> */
    private array $ring = [];

    private int $cursor = 0;

    public function __construct(
        private readonly int $capacity = 1000,
    ) {
        if ($capacity < 1) {
            throw MiddlewareException::argumentBelowMinimum(middleware: self::class, argument: 'capacity', minimum: 1);
        }
    }

    public function process(object $event, string $listener, \Closure $next): void
    {
        $start = hrtime(true);

        try {
            $next($event);
        } finally {
            $this->record(new ListenerTiming(eventClass: $event::class, listenerName: $listener, durationMs: (float) (hrtime(true) - $start) / 1e6));
        }
    }

    public function reset(): void
    {
        $this->ring = [];
        $this->cursor = 0;
    }

    private function record(ListenerTiming $timing): void
    {
        if (count($this->ring) < $this->capacity) {
            $this->ring[] = $timing;

            return;
        }

        $this->ring[$this->cursor] = $timing;
        $this->cursor = ($this->cursor + 1) % $this->capacity;
    }
}
