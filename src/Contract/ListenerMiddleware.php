<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Contract;

/**
 * Wraps listener invocation with cross-cutting behavior.
 *
 * Middleware executes around each listener call, enabling logging,
 * timing, retry, circuit breaking (CircuitBreakerBridge) and other
 * concerns without modifying the listener itself.
 *
 * `$listener` is the stable identity produced by ListenerNameResolver;
 * key per-listener state by it. `$next` invokes the next middleware or,
 * at the end of the chain, the listener. Implementations must pass the
 * same event instance to `$next` (PSR-14) and must let the listener's
 * throwable propagate unless they deliberately handle it.
 *
 * ARFA 1.3 P2 (Reactive Flow Composition). Spec V4.0: contract without
 * the Interface suffix.
 *
 * @see https://www.php-fig.org/psr/psr-14/#dispatcher
 *
 * @package KaririCode\EventDispatcher\Contract
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @license MIT
 * @since   4.0.0
 */
interface ListenerMiddleware
{
    /**
     * Processes the event, optionally delegating to the next handler.
     *
     * @param object                   $event    The dispatched event
     * @param string                   $listener Human-readable listener identifier
     * @param \Closure(object): void   $next     Invokes the next middleware or the listener
     */
    public function process(object $event, string $listener, \Closure $next): void;
}
