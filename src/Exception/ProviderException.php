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
 * ```php
 * use KaririCode\EventDispatcher\Core\ListenerProvider;
 * use KaririCode\EventDispatcher\Exception\ProviderException;
 * use KaririCode\EventDispatcher\Integration\ConfiguratorBridge;
 *
 * $bridge = new ConfiguratorBridge(new ListenerProvider());
 *
 * try {
 *     $bridge->registerFromConfig(['listeners' => ['order.placed' => [['method' => 'send']]]]);
 * } catch (ProviderException $refused) {
 *     assert($refused->path === 'listeners.order.placed.0');
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-003, ADR-010, ADR-012; Specification 4.8.1 §8.4, errata E-047; family
 * Configuration of kariricode/contract. ARFA 1.3 P5: coded failures.
 *
 * @see https://www.php-fig.org/psr/psr-14/#listener-provider
 *
 * @api
 */
final class ProviderException extends ConfigurationException implements EventDispatcherException
{
    /** The provider class that takes no registrations. */
    public private(set) ?string $providerClass = null;

    /** The dot path of the configuration entry that is malformed. */
    public private(set) ?string $path = null;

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
        $unsupported = new self(
            EdCode::RegistrationNotSupported,
            "Provider '{$providerClass}' does not support listener registration;"
            . ' register listeners on the provider directly or use a Contract\\ListenerProvider',
        );
        $unsupported->providerClass = $providerClass;

        return $unsupported;
    }

    public static function listenersNotAnArray(): self
    {
        $invalid = new self(EdCode::InvalidConfiguration, "Invalid listener configuration at 'listeners': expected an array keyed by event type");
        $invalid->path = 'listeners';

        return $invalid;
    }

    public static function subscribersNotAList(): self
    {
        $invalid = new self(EdCode::InvalidConfiguration, "Invalid listener configuration at 'subscribers': expected a list of subscriber class names");
        $invalid->path = 'subscribers';

        return $invalid;
    }

    public static function bindingsNotAList(string $path): self
    {
        $invalid = new self(EdCode::InvalidConfiguration, "Invalid listener configuration at '{$path}': expected a list of bindings");
        $invalid->path = $path;

        return $invalid;
    }

    public static function bindingMalformed(string $path): self
    {
        $invalid = new self(EdCode::InvalidConfiguration, "Invalid listener configuration at '{$path}': expected ['service' => string, 'method' => ?string, 'priority' => ?int]");
        $invalid->path = $path;

        return $invalid;
    }

    public static function subscriberNotAClassName(string $path): self
    {
        $invalid = new self(EdCode::InvalidConfiguration, "Invalid listener configuration at '{$path}': expected a class name");
        $invalid->path = $path;

        return $invalid;
    }

    public static function bindingRepeated(string $path): self
    {
        $invalid = new self(EdCode::InvalidConfiguration, "Invalid listener configuration at '{$path}': the listener is already registered by this bridge");
        $invalid->path = $path;

        return $invalid;
    }

    /**
     * @deprecated 5.1.0 Removed in 6.0.0: use the named constructor of the entry, such as bindingMalformed() (Specification 4.8.1 §8.4; ADR-012).
     */
    public static function invalidConfiguration(string $path, string $expectation): self
    {
        $invalid = new self(EdCode::InvalidConfiguration, "Invalid listener configuration at '{$path}': expected {$expectation}");
        $invalid->path = $path;

        return $invalid;
    }
}
