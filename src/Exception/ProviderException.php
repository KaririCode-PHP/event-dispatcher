<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Exception;

use KaririCode\Exception\ConfigurationException;

/**
 * A provider used or configured against its rules: a wildcard pattern of
 * the wrong form, registration on a provider that cannot register, a
 * listener configuration entry of the wrong shape.
 *
 * Preconditions: thrown when the pattern, provider or configuration is
 * given, never while dispatching.
 *
 * Thread-safety: an exception belongs to the call that threw it.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     try {
 *         $bridge->registerFromConfig($config);
 *     } catch (ProviderException $e) {
 *         $badEntry = $e->errorCode === EdCode::InvalidConfiguration;
 *     }
 *
 * References: ADR-003, ADR-010; Spec V4.3.3 §8.4, errata E-047; family
 * Configuration of kariricode/contract. ARFA 1.3 P5: coded failures.
 *
 * @see https://www.php-fig.org/psr/psr-14/#listener-provider
 *
 * @api
 */
final class ProviderException extends ConfigurationException implements EventDispatcherException
{
    private function __construct(EdCode $code, string $message)
    {
        parent::__construct(errorCode: $code, message: $message);
    }

    public static function invalidPattern(): self
    {
        return new self(EdCode::InvalidPattern, "Invalid wildcard pattern: expected a type-name prefix followed by a single trailing '*'");
    }

    public static function registrationNotSupported(string $providerClass): self
    {
        return new self(
            EdCode::RegistrationNotSupported,
            "Provider '{$providerClass}' does not support listener registration;"
            . ' register listeners on the provider directly or use a Contract\ListenerProvider',
        );
    }

    public static function invalidConfiguration(string $path, string $expectation): self
    {
        return new self(EdCode::InvalidConfiguration, "Invalid listener configuration at '{$path}': expected {$expectation}");
    }
}
