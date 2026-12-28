<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Exception;

use KaririCode\Exception\ConfigurationException;

/**
 * A listener or subscriber that cannot be registered or called as
 * declared: not callable, a method that is not public, a class that does
 * not exist, a subscriber binding of the wrong shape.
 *
 * Preconditions: thrown at registration or discovery, before any event is
 * dispatched, except notCallable() for a PSR-14 provider that yields a
 * non-callable at dispatch.
 *
 * Thread-safety: an exception belongs to the call that threw it.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\EventDispatcher\Core\ListenerProvider;
 * use KaririCode\EventDispatcher\Exception\EdCode;
 * use KaririCode\EventDispatcher\Exception\InvalidListenerException;
 * use KaririCode\EventDispatcher\Integration\ClassDiscoveryBridge;
 *
 * $bridge = new ClassDiscoveryBridge(new ListenerProvider());
 *
 * try {
 *     $bridge->registerFromClasses(['Shop\\MissingListener']);
 * } catch (InvalidListenerException $refused) {
 *     assert($refused->errorCode === EdCode::ListenerClassNotFound);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-010, ADR-012; Specification 4.8.1 §8.4, errata E-047; family
 * Configuration of kariricode/contract. ARFA 1.3 P5: coded failures.
 *
 * @see https://www.php-fig.org/psr/psr-14/#listeners
 *
 * @api
 */
final class InvalidListenerException extends ConfigurationException implements EventDispatcherException
{
    /** The type of a listener that is not callable. */
    public private(set) ?string $listenerType = null;

    /** The listener or subscriber class. */
    public private(set) ?string $className = null;

    /** The method that is not a public callable one. */
    public private(set) ?string $method = null;

    /** The event name of a subscriber binding of the wrong shape. */
    public private(set) ?string $eventName = null;

    private function __construct(EdCode $code, string $message)
    {
        parent::__construct(errorCode: $code, message: $message);
    }

    public static function notCallable(mixed $listener): self
    {
        $type = get_debug_type($listener);
        $invalid = new self(EdCode::ListenerNotCallable, "A listener of type '{$type}' is not callable");
        $invalid->listenerType = $type;

        return $invalid;
    }

    public static function invalidMethod(string $className, string $method): self
    {
        $invalid = new self(EdCode::InvalidListenerMethod, "Listener '{$className}::{$method}' is not a public callable method");
        $invalid->className = $className;
        $invalid->method = $method;

        return $invalid;
    }

    public static function classNotFound(string $className): self
    {
        $missing = new self(EdCode::ListenerClassNotFound, "Listener class '{$className}' does not exist");
        $missing->className = $className;

        return $missing;
    }

    public static function notASubscriber(string $className): self
    {
        $invalid = new self(EdCode::NotASubscriber, "Class '{$className}' does not implement EventSubscriber");
        $invalid->className = $className;

        return $invalid;
    }

    public static function invalidSubscription(string $subscriberClass, string $eventName): self
    {
        $invalid = new self(
            EdCode::InvalidSubscription,
            "Subscriber '{$subscriberClass}' declares an invalid binding for '{$eventName}':"
            . " expected 'method', ['method', int] or [['method', int], ...]",
        );
        $invalid->className = $subscriberClass;
        $invalid->eventName = $eventName;

        return $invalid;
    }
}
