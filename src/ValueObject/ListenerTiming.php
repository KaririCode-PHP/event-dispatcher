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
 * ```php
 * use KaririCode\EventDispatcher\ValueObject\ListenerTiming;
 *
 * $timings = [
 *     new ListenerTiming('OrderPlaced', 'mailer::send', 42.0),
 *     new ListenerTiming('OrderPlaced', 'audit::record', 1.5),
 * ];
 *
 * assert(array_sum(array_column($timings, 'durationMs')) === 43.5);
 * ```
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
