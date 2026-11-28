<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Exception;

/**
 * Thrown by the ecosystem bridges (circuit breaker, rate limiter,
 * observability, processor pipeline).
 *
 * Bridges are duck-typed so the sibling packages stay optional. Each
 * bridge validates its collaborator on construction and every value it
 * receives back, and reports mismatches here instead of failing later
 * with "Call to undefined method".
 *
 * ARFA 1.3 P4 (Protocol Agnosticism) and P5. Spec V4.0: semantic
 * factories, no generic RuntimeException.
 *
 * @see https://www.php-fig.org/psr/psr-14/#error-handling
 *
 * @package KaririCode\EventDispatcher\Exception
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @license MIT
 * @since   4.1.0
 */
final class IntegrationException extends EventDispatcherException
{
    public const int CIRCUIT_OPEN = 8150;
    public const int RATE_LIMIT_EXCEEDED = 8151;
    public const int EVENT_SUBSTITUTED = 8152;
    public const int INCOMPATIBLE_COLLABORATOR = 8153;
    public const int UNEXPECTED_RESULT = 8154;

    public static function circuitOpen(string $listener): self
    {
        return new self(
            "Circuit breaker for listener [{$listener}] is open",
            self::CIRCUIT_OPEN,
        );
    }

    public static function rateLimitExceeded(string $listener, int $retryAfter): self
    {
        return new self(
            "Rate limit exceeded for listener [{$listener}] — retry after {$retryAfter}s",
            self::RATE_LIMIT_EXCEEDED,
        );
    }

    public static function eventSubstituted(string $eventClass, string $returnedType): self
    {
        return new self(
            "Pipeline returned [{$returnedType}] for event [{$eventClass}]; PSR-14 requires every"
            . ' listener to receive the dispatched instance — mutate it in place instead',
            self::EVENT_SUBSTITUTED,
        );
    }

    public static function incompatibleCollaborator(string $bridge, string $role, string $expected): self
    {
        return new self(
            "[{$bridge}] requires a {$role} exposing {$expected}",
            self::INCOMPATIBLE_COLLABORATOR,
        );
    }

    public static function unexpectedResult(string $bridge, string $expected): self
    {
        return new self(
            "[{$bridge}] received an unexpected result: expected {$expected}",
            self::UNEXPECTED_RESULT,
        );
    }
}
