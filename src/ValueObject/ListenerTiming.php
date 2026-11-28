<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\ValueObject;

/**
 * Duration of one listener invocation, as recorded by TimingMiddleware.
 *
 * ARFA 1.3 P1 (Immutable State Transformation) and P5 (Continuous
 * Observability). Spec V4.0 Type Taxonomy: Value Object.
 *
 * @see https://www.php.net/manual/en/function.hrtime.php
 *
 * @package KaririCode\EventDispatcher\ValueObject
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @license MIT
 * @since   4.1.0
 */
final readonly class ListenerTiming
{
    public function __construct(
        public string $eventClass,
        public string $listenerName,
        public float $durationMs,
    ) {
    }
}
