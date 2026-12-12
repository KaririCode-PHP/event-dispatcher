<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Exception;

use KaririCode\Exception\RuntimeException;

/**
 * A listener not run because a bridge refused the call at that moment: its
 * circuit is open or its rate limit is spent.
 *
 * Preconditions: thrown only by the resilience bridges configured not to
 * skip silently (`silentOnOpen: false`, `silentOnLimit: false`); the
 * listener did not run.
 *
 * Thread-safety: an exception belongs to the call that threw it.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     try {
 *         $dispatcher->dispatch(new OrderPlaced($id));
 *     } catch (IntegrationException $e) {
 *         $later = $e->errorCode === EdCode::RateLimitExceeded;
 *     }
 *
 * References: ADR-005, ADR-010, ADR-011; Spec V4.3.3 §8.4; family Runtime
 * of kariricode/contract. ARFA 1.3 P5: coded failures.
 *
 * @see https://martinfowler.com/bliki/CircuitBreaker.html
 *
 * @api
 */
final class IntegrationException extends RuntimeException implements EventDispatcherException
{
    private function __construct(EdCode $code, string $message)
    {
        parent::__construct(errorCode: $code, message: $message);
    }

    public static function circuitOpen(string $listener): self
    {
        return new self(EdCode::CircuitOpen, "The circuit of listener '{$listener}' is open");
    }

    public static function rateLimitExceeded(string $listener, int $retryAfter): self
    {
        return new self(
            EdCode::RateLimitExceeded,
            "The rate limit of listener '{$listener}' is spent; retry after {$retryAfter}s",
        );
    }
}
