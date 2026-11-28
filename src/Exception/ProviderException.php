<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Exception;

/**
 * Thrown when a listener provider cannot resolve or register listeners.
 *
 * Code 8120 (duplicate listener) was declared in 4.0.x but never thrown;
 * it is retired and must not be reused.
 *
 * ARFA 1.3 P5: stable codes. Spec V4.0: semantic factories.
 *
 * @see https://www.php-fig.org/psr/psr-14/#listener-provider
 *
 * @package KaririCode\EventDispatcher\Exception
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @license MIT
 * @since   4.0.0
 */
final class ProviderException extends EventDispatcherException
{
    public const int RESOLUTION_FAILED = 8121;
    public const int INVALID_PATTERN = 8122;
    public const int REGISTRATION_NOT_SUPPORTED = 8123;
    public const int INVALID_CONFIGURATION = 8124;

    public static function resolutionFailed(string $serviceId, \Throwable $previous): self
    {
        return new self(
            "Failed to resolve listener service [{$serviceId}] from container: {$previous->getMessage()}",
            self::RESOLUTION_FAILED,
            $previous,
        );
    }

    public static function invalidPattern(string $pattern): self
    {
        return new self(
            "Invalid wildcard pattern [{$pattern}]: expected a type-name prefix followed by a single trailing '*'",
            self::INVALID_PATTERN,
        );
    }

    public static function registrationNotSupported(string $providerClass): self
    {
        return new self(
            "Provider [{$providerClass}] does not support listener registration;"
            . ' register listeners on the provider directly or use a Contract\ListenerProvider',
            self::REGISTRATION_NOT_SUPPORTED,
        );
    }

    public static function invalidConfiguration(string $path, string $expectation): self
    {
        return new self(
            "Invalid listener configuration at [{$path}]: {$expectation}",
            self::INVALID_CONFIGURATION,
        );
    }
}
