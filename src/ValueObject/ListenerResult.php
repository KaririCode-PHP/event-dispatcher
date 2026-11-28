<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\ValueObject;

/**
 * Immutable outcome of a single listener invocation.
 *
 * ARFA 1.3 P1 (Immutable State Transformation) and P5 (Continuous
 * Observability). Spec V4.0 Type Taxonomy: Value Object.
 *
 * @see https://www.php-fig.org/psr/psr-14/#error-handling
 *
 * @package KaririCode\EventDispatcher\ValueObject
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @license MIT
 * @since   4.0.0
 */
final readonly class ListenerResult
{
    public function __construct(
        public string $listenerName,
        public float $durationMs,
        public bool $succeeded,
        public ?\Throwable $error = null,
    ) {
    }
}
