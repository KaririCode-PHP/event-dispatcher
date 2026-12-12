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
 *     try {
 *         $bridge->registerFromClasses([OrderListener::class]);
 *     } catch (InvalidListenerException $e) {
 *         $missing = $e->errorCode === EdCode::ListenerClassNotFound;
 *     }
 *
 * References: ADR-010; Spec V4.3.3 §8.4, errata E-047; family
 * Configuration of kariricode/contract. ARFA 1.3 P5: coded failures.
 *
 * @see https://www.php-fig.org/psr/psr-14/#listeners
 *
 * @api
 */
final class InvalidListenerException extends ConfigurationException implements EventDispatcherException
{
    private function __construct(EdCode $code, string $message)
    {
        parent::__construct(errorCode: $code, message: $message);
    }

    public static function notCallable(mixed $listener): self
    {
        return new self(EdCode::ListenerNotCallable, "A listener of type '" . get_debug_type($listener) . "' is not callable");
    }

    public static function invalidMethod(string $className, string $method): self
    {
        return new self(EdCode::InvalidListenerMethod, "Listener '{$className}::{$method}' is not a public callable method");
    }

    public static function classNotFound(string $className): self
    {
        return new self(EdCode::ListenerClassNotFound, "Listener class '{$className}' does not exist");
    }

    public static function notASubscriber(string $className): self
    {
        return new self(EdCode::NotASubscriber, "Class '{$className}' does not implement EventSubscriber");
    }

    public static function invalidSubscription(string $subscriberClass, string $eventName): self
    {
        return new self(
            EdCode::InvalidSubscription,
            "Subscriber '{$subscriberClass}' declares an invalid binding for '{$eventName}':"
            . " expected 'method', ['method', int] or [['method', int], ...]",
        );
    }
}
