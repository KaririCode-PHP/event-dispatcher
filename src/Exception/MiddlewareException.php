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
 * ```php
 * use KaririCode\EventDispatcher\Core\Middleware\RetryMiddleware;
 * use KaririCode\EventDispatcher\Exception\EdCode;
 * use KaririCode\EventDispatcher\Exception\MiddlewareException;
 *
 * try {
 *     new RetryMiddleware(maxAttempts: 0);
 * } catch (MiddlewareException $refused) {
 *     assert($refused->errorCode === EdCode::InvalidMiddlewareArgument);
 *     assert($refused->argument === 'maxAttempts');
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-002, ADR-010, ADR-011, ADR-012; Specification 4.8.1 §8.4, errata E-047;
 * family Configuration of kariricode/contract. ARFA 1.3 P5: coded
 * failures.
 *
 * @see https://www.php-fig.org/psr/psr-14/
 *
 * @api
 */
final class MiddlewareException extends ConfigurationException implements EventDispatcherException
{
    /** The middleware or bridge class that refused its settings. */
    public private(set) ?string $middleware = null;

    /** The constructor argument outside its range. */
    public private(set) ?string $argument = null;

    /** The smallest value the argument takes. */
    public private(set) int|float|null $minimum = null;

    /** What the collaborator was to be: tracer, metrics collector, circuit. */
    public private(set) ?string $role = null;

    private function __construct(EdCode $code, string $message)
    {
        parent::__construct(errorCode: $code, message: $message);
    }

    public static function argumentBelowMinimum(string $middleware, string $argument, int|float $minimum): self
    {
        $shown = \is_float($minimum) ? number_format(num: $minimum, decimals: 1, decimal_separator: '.', thousands_separator: '') : (string) $minimum;
        $invalid = new self(EdCode::InvalidMiddlewareArgument, "Invalid '{$argument}' for '{$middleware}': expected >= {$shown}");
        $invalid->middleware = $middleware;
        $invalid->argument = $argument;
        $invalid->minimum = $minimum;

        return $invalid;
    }

    public static function tracerWithoutStartSpan(string $bridge): self
    {
        $incompatible = new self(EdCode::IncompatibleCollaborator, "'{$bridge}' requires a tracer providing startSpan(string \$name, array \$attributes)");
        $incompatible->middleware = $bridge;
        $incompatible->role = 'tracer';

        return $incompatible;
    }

    public static function metricsWithoutIncrementAndHistogram(string $bridge): self
    {
        $incompatible = new self(EdCode::IncompatibleCollaborator, "'{$bridge}' requires a metrics collector providing increment(string, array) and histogram(string, float, array)");
        $incompatible->middleware = $bridge;
        $incompatible->role = 'metrics collector';

        return $incompatible;
    }

    public static function notACircuitBreaker(string $bridge): self
    {
        $incompatible = new self(EdCode::IncompatibleCollaborator, "'{$bridge}' requires a circuit providing KaririCode\\Contract\\Resilience\\CircuitBreaker");
        $incompatible->middleware = $bridge;
        $incompatible->role = 'circuit';

        return $incompatible;
    }

    /**
     * @deprecated 5.1.0 Removed in 6.0.0: use argumentBelowMinimum(), which takes the minimum as a number (Specification 4.8.1 §8.4; ADR-012).
     */
    public static function invalidArgument(string $middleware, string $argument, string $constraint): self
    {
        $invalid = new self(
            EdCode::InvalidMiddlewareArgument,
            "Invalid '{$argument}' for '{$middleware}': expected {$constraint}",
        );
        $invalid->middleware = $middleware;
        $invalid->argument = $argument;

        return $invalid;
    }

    /**
     * @deprecated 5.1.0 Removed in 6.0.0: use tracerWithoutStartSpan(), metricsWithoutIncrementAndHistogram() or notACircuitBreaker() (Specification 4.8.1 §8.4; ADR-012).
     */
    public static function incompatibleCollaborator(string $bridge, string $role, string $expected): self
    {
        $incompatible = new self(
            EdCode::IncompatibleCollaborator,
            "'{$bridge}' requires a {$role} providing {$expected}",
        );
        $incompatible->middleware = $bridge;
        $incompatible->role = $role;

        return $incompatible;
    }
}
