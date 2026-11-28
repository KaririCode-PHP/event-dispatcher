<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Exception;

/**
 * Thrown when a listener middleware is constructed with invalid options.
 *
 * Validation happens in the constructor so a misconfigured middleware
 * never silently skips or mangles listener execution.
 *
 * ARFA 1.3 P5: stable codes. Spec V4.0: semantic factories (Fail Fast).
 *
 * @see https://www.php-fig.org/psr/psr-14/#dispatcher
 *
 * @package KaririCode\EventDispatcher\Exception
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @license MIT
 * @since   4.1.0
 */
final class MiddlewareException extends EventDispatcherException
{
    public const int INVALID_ARGUMENT = 8130;

    public static function invalidArgument(
        string $middleware,
        string $argument,
        int|float $value,
        string $constraint,
    ): self {
        return new self(
            "Invalid [{$argument}] for [{$middleware}]: got {$value}, expected {$constraint}",
            self::INVALID_ARGUMENT,
        );
    }
}
