<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\ValueObject;

/**
 * Outcome of one listener invocation within a DispatchResult: its name,
 * duration, success and, when it failed, the throwable.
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
 * use KaririCode\EventDispatcher\ValueObject\ListenerResult;
 *
 * $result = new ListenerResult('mailer::send', 73.5, false, new RuntimeException('timeout'));
 *
 * assert(!$result->succeeded && $result->durationMs > 50.0);
 * assert($result->error?->getMessage() === 'timeout');
 * ```
 *
 * References: SPEC-001; Spec V4.3.3 §5.2, §8.2. ARFA 1.3 P1 and P5: an
 * immutable, observable record.
 *
 * @see https://www.php-fig.org/psr/psr-14/#error-handling
 *
 * @api
 */
final readonly class ListenerResult
{
    public function __construct(
        public string $listenerName,
        public float $durationMs,
        public bool $succeeded,
        public ?\Throwable $error = null,
    ) {}
}
