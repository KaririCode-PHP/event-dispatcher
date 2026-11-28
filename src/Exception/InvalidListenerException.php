<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Exception;

/**
 * Thrown when a listener or subscriber definition is unusable.
 *
 * Raised at registration or discovery time, never while dispatching,
 * so misconfiguration fails at boot instead of on the first event.
 *
 * Codes 8111-8113 were declared in 4.0.x but never thrown; they are
 * retired and must not be reused.
 *
 * ARFA 1.3 P5: stable codes. Spec V4.0: semantic factories (Fail Fast).
 *
 * @see https://www.php-fig.org/psr/psr-14/#listeners
 *
 * @package KaririCode\EventDispatcher\Exception
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @license MIT
 * @since   4.0.0
 */
final class InvalidListenerException extends EventDispatcherException
{
    public const int NOT_CALLABLE = 8110;
    public const int INVALID_METHOD = 8114;
    public const int CLASS_NOT_FOUND = 8115;
    public const int NOT_A_SUBSCRIBER = 8116;
    public const int INVALID_SUBSCRIPTION = 8117;

    public static function notCallable(mixed $listener): self
    {
        $type = get_debug_type($listener);

        return new self(
            "Listener of type [{$type}] is not callable",
            self::NOT_CALLABLE,
        );
    }

    public static function invalidMethod(string $className, string $method): self
    {
        return new self(
            "Listener [{$className}::{$method}] is not a public callable method",
            self::INVALID_METHOD,
        );
    }

    public static function classNotFound(string $className): self
    {
        return new self(
            "Listener class [{$className}] does not exist",
            self::CLASS_NOT_FOUND,
        );
    }

    public static function notASubscriber(string $className): self
    {
        return new self(
            "Class [{$className}] does not implement EventSubscriber",
            self::NOT_A_SUBSCRIBER,
        );
    }

    public static function invalidSubscription(string $subscriberClass, string $eventName): self
    {
        return new self(
            "Subscriber [{$subscriberClass}] declares an invalid binding for [{$eventName}]:"
            . " expected 'method', ['method', int] or [['method', int], ...]",
            self::INVALID_SUBSCRIPTION,
        );
    }
}
