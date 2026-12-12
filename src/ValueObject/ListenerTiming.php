<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\ValueObject;

/**
 * Duration of one listener invocation, as TimingMiddleware records it.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $total = array_sum(array_map(static fn(ListenerTiming $t): float => $t->durationMs, $timing->measurements));
 *
 * References: ADR-002; Spec V4.3.3 §5.2. ARFA 1.3 P1 and P5: an immutable,
 * observable record.
 *
 * @see https://www.php.net/manual/en/function.hrtime.php
 *
 * @api
 */
final readonly class ListenerTiming
{
    public function __construct(
        public string $eventClass,
        public string $listenerName,
        public float $durationMs,
    ) {}
}
