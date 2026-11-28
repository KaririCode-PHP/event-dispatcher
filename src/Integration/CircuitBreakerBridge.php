<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Integration;

use KaririCode\EventDispatcher\Contract\ListenerMiddleware;
use KaririCode\EventDispatcher\Exception\IntegrationException;

/**
 * Per-listener circuit breaking delegated to kariricode/circuit-breaker.
 *
 * The resolver maps a listener name to a circuit. Any object exposing
 * `isAvailable(): bool` and `call(callable): mixed` works — the API of
 * KaririCode\CircuitBreaker\CircuitBreaker — so the package stays an
 * optional dependency (duck typing, validated on every resolution).
 *
 * ```php
 * $dispatcher->addMiddleware(new CircuitBreakerBridge(
 *     static fn (string $listener) => $registry->circuit('listener:' . $listener),
 * ));
 * ```
 *
 * Open circuit: the listener is skipped (default) or, with
 * `silentOnOpen: false`, IntegrationException::circuitOpen() (8150) is
 * thrown. Listener failures propagate unchanged after the breaker has
 * recorded them (PSR-14). In HALF_OPEN the breaker may still reject a
 * call admitted by isAvailable() once its probe quota is used up; that
 * rejection surfaces as the breaker's own exception.
 *
 * Since 4.1.0 this bridge is the only circuit breaker in the package:
 * the built-in CircuitBreakerMiddleware duplicated the ecosystem library
 * and was removed.
 *
 * ARFA 1.3 P3 (Adaptive Context Awareness). Spec V4.0: integration
 * without duplication.
 *
 * @see https://martinfowler.com/bliki/CircuitBreaker.html
 *
 * @package KaririCode\EventDispatcher\Integration
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @license MIT
 * @since   4.0.0
 */
final readonly class CircuitBreakerBridge implements ListenerMiddleware
{
    /**
     * @param \Closure(string): mixed $circuitResolver listener name → circuit
     */
    public function __construct(
        private \Closure $circuitResolver,
        private bool $silentOnOpen = true,
    ) {
    }

    public function process(object $event, string $listener, \Closure $next): void
    {
        $circuit = ($this->circuitResolver)($listener);

        if (!is_object($circuit) || !method_exists($circuit, 'isAvailable') || !method_exists($circuit, 'call')) {
            throw IntegrationException::incompatibleCollaborator(
                self::class,
                'circuit',
                'isAvailable(): bool and call(callable): mixed',
            );
        }

        if ($circuit->isAvailable() !== true) {
            if ($this->silentOnOpen) {
                return;
            }

            throw IntegrationException::circuitOpen($listener);
        }

        $circuit->call(static function () use ($event, $next): void {
            $next($event);
        });
    }
}
