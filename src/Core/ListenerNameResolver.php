<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Core;

use KaririCode\EventDispatcher\Contract\NamedListener;
use KaririCode\EventDispatcher\Exception\InvalidListenerException;

/**
 * Derives a stable, readable identity for any PHP callable, the key of all
 * per-listener middleware state.
 *
 *   NamedListener          → its declared $listenerName
 *   [$object, 'method']    → Class::method
 *   'Class::method', 'fn'  → the string itself
 *   invokable object       → Class::__invoke
 *   first-class callable   → Class::method or the function name
 *   anonymous closure      → {closure:Scope::method():line}, or
 *                            {closure:/path/file.php:line} at file scope
 *
 * Anonymous closures are named after their definition site (PHP 8.4
 * closure names), so two closures share a name only when defined on the
 * same line. Before 4.1.0 every closure was "Closure" and all of them
 * shared one circuit, one rate-limit bucket and one metric series.
 *
 * Preconditions: none.
 *
 * Thread-safety: stateless.
 *
 * Side effects: none; closures are inspected through reflection.
 *
 * Example:
 *
 * ```php
 * use KaririCode\EventDispatcher\Core\ListenerNameResolver;
 *
 * final class AuditLog
 * {
 *     public function record(object $event): void {}
 * }
 *
 * $name = (new ListenerNameResolver())->resolve([new AuditLog(), 'record']);
 *
 * assert($name === 'AuditLog::record');
 * ```
 *
 * References: ADR-008; Spec V4.3.3 §14. ARFA 1.3 P5: stable identities keep
 * metrics and traces attributable.
 *
 * @see https://www.php.net/manual/en/reflectionfunction.construct.php
 *
 * @api
 */
final readonly class ListenerNameResolver
{
    public function resolve(callable $listener): string
    {
        /**
         * PHPStan does not narrow `callable` to its three forms and needs the
         * last two arms; Psalm narrows it and sees the default as unreachable
         * (E-077).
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
