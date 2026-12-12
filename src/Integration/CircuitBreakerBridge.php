<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Integration;

use KaririCode\Contract\Resilience\CircuitBreaker;
use KaririCode\EventDispatcher\Contract\ListenerMiddleware;
use KaririCode\EventDispatcher\Exception\IntegrationException;
use KaririCode\EventDispatcher\Exception\MiddlewareException;

/**
 * Listener middleware that runs each listener inside the circuit breaker
 * its name resolves to, so a failing listener stops being called until
 * its circuit recovers.
 *
 * Preconditions: the resolver returns a kariricode/contract
 * `CircuitBreaker` for every listener name; kariricode/circuit-breaker
 * provides one per name through its registry. Anything else fails with
 * MiddlewareException::incompatibleCollaborator() (ED_8153).
 *
 * Thread-safety: holds no state; the circuits keep their own.
 *
 * Side effects: calls the resolver once per invocation and the circuit's
 * isOpen() and execute(). An open circuit skips the listener, or throws
 * IntegrationException::circuitOpen() (ED_8150) with `silentOnOpen:
 * false`. A listener's own throwable propagates unchanged after the
 * circuit has recorded it (PSR-14). A half-open circuit may still reject
 * a call once its trial quota is used; that rejection is the circuit's
 * own exception.
 *
 * Example:
 *
 *     $dispatcher->addMiddleware(new CircuitBreakerBridge(
 *         static fn(string $listener): CircuitBreaker => $registry->get('listener:' . $listener),
 *     ));
 *
 * References: ADR-005, ADR-011; Spec V4.3.3 §31; kariricode/contract
 * `Resilience\CircuitBreaker`. ARFA 1.3 P4: the dispatcher depends on the
 * contract, never on a circuit implementation.
 *
 * @see https://martinfowler.com/bliki/CircuitBreaker.html
 *
 * @api
 */
final readonly class CircuitBreakerBridge implements ListenerMiddleware
{
    /**
     * @param \Closure(string): CircuitBreaker $circuitResolver listener name → circuit
     */
    public function __construct(
        private \Closure $circuitResolver,
        private bool $silentOnOpen = true,
    ) {}

    #[\Override]
    public function process(object $event, string $listener, \Closure $next): void
    {
        $circuit = ($this->circuitResolver)($listener);

        if (!$circuit instanceof CircuitBreaker) {
            throw MiddlewareException::incompatibleCollaborator(bridge: self::class, role: 'circuit', expected: CircuitBreaker::class);
        }

        if ($circuit->isOpen()) {
            if ($this->silentOnOpen) {
                return;
            }

            throw IntegrationException::circuitOpen($listener);
        }

        $circuit->execute(static function () use ($event, $next): void {
            $next($event);
        });
    }
}
