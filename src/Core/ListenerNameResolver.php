<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Core;

use KaririCode\EventDispatcher\Contract\NamedListener;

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
        if ($listener instanceof NamedListener) {
            return $listener->listenerName;
        }

        if ($listener instanceof \Closure) {
            return $this->closureName($listener);
        }

        if (is_array($listener)) {
            [$target, $method] = $listener;

            return (is_object($target) ? $target::class : $target) . '::' . $method;
        }

        if (is_object($listener)) {
            return $listener::class . '::__invoke';
        }

        return is_string($listener) ? $listener : get_debug_type($listener);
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
