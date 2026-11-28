<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Enum;

/**
 * Semantic priority levels for listener ordering.
 *
 * Higher numeric weight executes first. Custom integer priorities are
 * also accepted by the provider; this enum provides well-known anchors.
 *
 * Execution order for equal priority follows FIFO registration order.
 *
 * ARFA 1.3 P2 (Reactive Flow Composition). Spec V4.0 Enum Policy: pure
 * enum; the numeric weight is behaviour, not a backing value.
 *
 * @see https://www.php.net/manual/en/language.enumerations.php
 *
 * @package KaririCode\EventDispatcher\Enum
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @license MIT
 * @since   4.0.0
 */
enum ListenerPriority
{
    /** Observes without modifying — always runs last (weight -256). */
    case Monitor;

    /** Default application-level priority (weight 0). */
    case Normal;

    /** Runs before Normal — infrastructure concerns (weight 128). */
    case High;

    /** Runs before all others — security gates, auth checks (weight 256). */
    case Critical;

    // ── Numeric Weight ───────────────────────────────────────────────────
    public function weight(): int
    {
        return match ($this) {
            self::Monitor => -256,
            self::Normal => 0,
            self::High => 128,
            self::Critical => 256,
        };
    }
}
