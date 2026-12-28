<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Enum;

/**
 * Named priority levels for listener ordering; a higher weight runs first.
 *
 * The provider also accepts any integer priority; these are well-known
 * anchors. Equal priorities keep their registration order.
 *
 * Preconditions: none.
 *
 * Thread-safety: an enum; immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\EventDispatcher\Enum\ListenerPriority;
 *
 * assert(ListenerPriority::Critical->weight() > ListenerPriority::High->weight());
 * assert(ListenerPriority::Normal->weight() === 0);
 * ```
 *
 * References: ADR-001; Spec V4.3.3 §10 (a pure enum: the weight is
 * behaviour, not a backing value). ARFA 1.3 P4: ordering independent of
 * transport.
 *
 * @see https://www.php.net/manual/en/language.enumerations.php
 *
 * @api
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
