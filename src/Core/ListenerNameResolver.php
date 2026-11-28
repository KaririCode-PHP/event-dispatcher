<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Core;

use KaririCode\EventDispatcher\Contract\NamedListener;
use KaririCode\EventDispatcher\Exception\InvalidListenerException;

/**
 * Derives a stable, human-readable identity for any PHP callable.
 *
 * Middleware keys per-listener state by this name, so distinct listeners
 * must never share one. Resolution order:
 *
 *   NamedListener             → its declared $listenerName
 *   [$object, 'method']       → Class::method
 *   'Class::method' / 'fn'    → the string itself
 *   invokable object          → Class::__invoke
 *   first-class callable      → Class::method or function name
 *   anonymous closure         → {closure:Scope::method():line}, or
 *                               {closure:/path/file.php:line} at file scope
 *
 * Anonymous closures are named after their definition site (PHP 8.4
 * closure naming), so two closures share a name only when they are
 * defined on the same line. Before 4.1.0 every closure resolved to "Closure",
 * which made all closure listeners share one circuit, one rate-limit
 * bucket and one metric series.
 *
 * ARFA 1.3 P5 (Continuous Observability). Spec V4.0: stateless service.
 *
 * @see https://www.php.net/manual/en/reflectionfunction.construct.php
 *
 * @package KaririCode\EventDispatcher\Core
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @license MIT
 * @since   4.1.0
 */
final readonly class ListenerNameResolver
{
    public function resolve(callable $listener): string
    {
        /**
         * PHPStan does not narrow `callable` to its three forms and needs the
         * last two arms; Psalm narrows it and sees the default as unreachable.
         *
         * @psalm-suppress TypeDoesNotContainType
         */
        return match (true) {
            is_object($listener) => $this->objectName($listener),
            is_array($listener) => self::methodName($listener[0], $listener[1]),
            is_string($listener) => $listener,
            // A callable is an object, an array or a string; nothing else reaches here.
            default => throw InvalidListenerException::notCallable($listener),
        };
    }

    private static function methodName(object|string $target, string $method): string
    {
        return (is_object($target) ? $target::class : $target) . '::' . $method;
    }

    private function objectName(object $listener): string
    {
        if ($listener instanceof NamedListener) {
            return $listener->listenerName;
        }

        if ($listener instanceof \Closure) {
            return $this->closureName($listener);
        }

        return $listener::class . '::__invoke';
    }

    private function closureName(\Closure $closure): string
    {
        $reflection = new \ReflectionFunction($closure);
        $name = $reflection->getName();

        if (str_starts_with($name, '{closure')) {
            return $name;
        }

        $scope = $reflection->getClosureScopeClass();

        return $scope === null ? $name : $scope->getName() . '::' . $name;
    }
}
