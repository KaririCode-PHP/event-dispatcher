<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Contract;

/**
 * Step around each listener invocation: logging, timing, retry, circuit
 * breaking and rate limiting attach here without touching the listener.
 *
 * `$listener` is the stable identity produced by ListenerNameResolver; key
 * per-listener state by it. `$next` calls the next middleware or, at the end
 * of the chain, the listener.
 *
 * Preconditions: implementations pass the same event instance to `$next`
 * (PSR-14) and let the listener's throwable propagate unless they handle it
 * on purpose.
 *
 * Thread-safety: one instance serves every dispatch; state keyed by
 * listener belongs to the implementation.
 *
 * Side effects: whatever the implementation adds around `$next`.
 *
 * Example:
 *
 * ```php
 * use KaririCode\EventDispatcher\Contract\ListenerMiddleware;
 * use KaririCode\EventDispatcher\Core\EventDispatcher;
 * use KaririCode\EventDispatcher\Core\ListenerProvider;
 *
 * final class OrderPlaced
 * {
 *     public function __construct(public string $orderId) {}
 * }
 *
 * $audit = new class implements ListenerMiddleware {
 *     public array $entries = [];
 *     public function process(object $event, string $listener, Closure $next): void
 *     {
 *         $this->entries[] = "before {$listener}";
 *         $next($event);
 *         $this->entries[] = 'after';
 *     }
 * };
 * $provider = new ListenerProvider();
 * $dispatcher = new EventDispatcher($provider);
 * $dispatcher->addMiddleware($audit);
 * $dispatcher->listen(OrderPlaced::class, 'spl_object_id');
 * $dispatcher->dispatch(new OrderPlaced('A-1001'));
 *
 * assert($audit->entries === ['before spl_object_id', 'after']);
 * ```
 *
 * References: ADR-002; SPEC-001; Spec V4.3.3 §16.3, §18. ARFA 1.3 P5:
 * cross-cutting observation without changing listeners.
 *
 * @see https://www.php-fig.org/psr/psr-14/#dispatcher
 *
 * @api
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
