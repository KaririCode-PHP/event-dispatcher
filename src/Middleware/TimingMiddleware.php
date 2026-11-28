<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Middleware;

use KaririCode\EventDispatcher\Contract\ListenerMiddleware;
use KaririCode\EventDispatcher\Exception\MiddlewareException;
use KaririCode\EventDispatcher\ValueObject\ListenerTiming;

/**
 * Records the wall-clock duration of every listener invocation.
 *
 * Keeps the most recent `$capacity` measurements in a ring buffer, so
 * memory stays bounded in long-running workers (before 4.1.0 the list
 * grew without limit). Failed invocations are measured too. For
 * exported metrics use ObservabilityBridge; this middleware is meant
 * for tests, profiling and debugging.
 *
 * ARFA 1.3 P5 (Continuous Observability). Spec V4.0: property hooks
 * instead of getters, Fail Fast on invalid capacity.
 *
 * @see https://www.php.net/manual/en/function.hrtime.php
 *
 * @package KaririCode\EventDispatcher\Middleware
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @license MIT
 * @since   4.0.0
 */
final class TimingMiddleware implements ListenerMiddleware
{
    /** @var list<ListenerTiming> chronological, oldest first */
    public array $measurements {
        get => [...array_slice($this->ring, $this->cursor), ...array_slice($this->ring, 0, $this->cursor)];
    }

    public float $totalDurationMs {
        get => array_sum(array_map(
            static fn (ListenerTiming $timing): float => $timing->durationMs,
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
            throw MiddlewareException::invalidArgument(self::class, 'capacity', $capacity, '>= 1');
        }
    }

    public function process(object $event, string $listener, \Closure $next): void
    {
        $start = hrtime(true);

        try {
            $next($event);
        } finally {
            $this->record(new ListenerTiming($event::class, $listener, (float) (hrtime(true) - $start) / 1e6));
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
