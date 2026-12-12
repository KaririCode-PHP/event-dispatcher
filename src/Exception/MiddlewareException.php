<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Exception;

use KaririCode\Exception\ConfigurationException;

/**
 * A listener middleware constructed with settings it cannot work with: an
 * option outside its range, or a collaborator that does not provide what
 * the bridge needs.
 *
 * Preconditions: thrown by the middleware's constructor, or by a bridge the
 * first time its resolver hands it the wrong collaborator.
 *
 * Thread-safety: an exception belongs to the call that threw it.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     try {
 *         new RetryMiddleware(maxAttempts: 0);
 *     } catch (MiddlewareException $e) {
 *         $outOfRange = $e->errorCode === EdCode::InvalidMiddlewareArgument;
 *     }
 *
 * References: ADR-002, ADR-010, ADR-011; Spec V4.3.3 §8.4, errata E-047;
 * family Configuration of kariricode/contract. ARFA 1.3 P5: coded
 * failures.
 *
 * @see https://www.php-fig.org/psr/psr-14/
 *
 * @api
 */
final class MiddlewareException extends ConfigurationException implements EventDispatcherException
{
    private function __construct(EdCode $code, string $message)
    {
        parent::__construct(errorCode: $code, message: $message);
    }

    public static function invalidArgument(string $middleware, string $argument, string $constraint): self
    {
        return new self(
            EdCode::InvalidMiddlewareArgument,
            "Invalid '{$argument}' for '{$middleware}': expected {$constraint}",
        );
    }

    public static function incompatibleCollaborator(string $bridge, string $role, string $expected): self
    {
        return new self(
            EdCode::IncompatibleCollaborator,
            "'{$bridge}' requires a {$role} providing {$expected}",
        );
    }
}
