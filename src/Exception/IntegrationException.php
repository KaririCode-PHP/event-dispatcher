<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Exception;

use KaririCode\Exception\RuntimeException;

/**
 * A listener not run because a bridge refused the call at that moment: its
 * circuit is open or its rate limit is spent.
 *
 * Preconditions: thrown only by the resilience bridges configured not to
 * skip silently (`silentOnOpen: false`, `silentOnLimit: false`); the
 * listener did not run.
 *
 * Thread-safety: an exception belongs to the call that threw it.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Contract\Resilience\CircuitBreaker;
 * use KaririCode\EventDispatcher\Core\EventDispatcher;
 * use KaririCode\EventDispatcher\Core\ListenerProvider;
 * use KaririCode\EventDispatcher\Exception\EdCode;
 * use KaririCode\EventDispatcher\Exception\IntegrationException;
 * use KaririCode\EventDispatcher\Integration\CircuitBreakerBridge;
 *
 * final class OrderPlaced
 * {
 *     public function __construct(public string $orderId) {}
 * }
 *
 * $open = new class implements CircuitBreaker {
 *     public function execute(callable $operation): mixed { return $operation(); }
 *     public function isOpen(): bool { return true; }
 * };
 * $provider = new ListenerProvider();
 * $dispatcher = new EventDispatcher($provider);
 * $dispatcher->addMiddleware(new CircuitBreakerBridge(static fn () => $open, silentOnOpen: false));
 * $dispatcher->listen(OrderPlaced::class, 'spl_object_id');
 *
 * try {
 *     $dispatcher->dispatch(new OrderPlaced('A-1001'));
 * } catch (IntegrationException $refused) {
 *     assert($refused->errorCode === EdCode::CircuitOpen);
 *     assert($refused->listener === 'spl_object_id');
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-005, ADR-010, ADR-011, ADR-012; Specification 4.8.1 §8.4; family Runtime
 * of kariricode/contract. ARFA 1.3 P5: coded failures.
 *
 * @see https://martinfowler.com/bliki/CircuitBreaker.html
 *
 * @api
 */
final class IntegrationException extends RuntimeException implements EventDispatcherException
{
    /** The listener whose circuit or rate limit refused the call. */
    public private(set) string $listener = '';

    /** Seconds until the rate limit lets the listener run again. */
    public private(set) ?int $retryAfter = null;

    private function __construct(EdCode $code, string $message)
    {
        parent::__construct(errorCode: $code, message: $message);
    }

    public static function circuitOpen(string $listener): self
    {
        $open = new self(EdCode::CircuitOpen, "The circuit of listener '{$listener}' is open");
        $open->listener = $listener;

        return $open;
    }

    public static function rateLimitExceeded(string $listener, int $retryAfter): self
    {
        $limited = new self(
            EdCode::RateLimitExceeded,
            "The rate limit of listener '{$listener}' is spent; retry after {$retryAfter}s",
        );
        $limited->listener = $listener;
        $limited->retryAfter = $retryAfter;

        return $limited;
    }
}
