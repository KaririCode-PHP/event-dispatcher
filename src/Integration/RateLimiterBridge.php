<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Integration;

use KaririCode\Contract\Resilience\RateLimiter;
use KaririCode\EventDispatcher\Contract\ListenerMiddleware;
use KaririCode\EventDispatcher\Exception\IntegrationException;
use KaririCode\EventDispatcher\Exception\MiddlewareException;

/**
 * Listener middleware that takes one rate-limit attempt per invocation, so
 * a listener runs no more often than its bucket allows.
 *
 * Preconditions: a kariricode/contract `RateLimiter`, such as the one of
 * kariricode/rate-limiter; `cost` ≥ 1 (MiddlewareException ED_8130).
 *
 * Thread-safety: holds no state; the limiter keeps the buckets.
 *
 * Side effects: calls `attempt("{keyPrefix}:{listener}", cost)` before
 * each invocation, which consumes from the bucket. The listener name is
 * URL-encoded in the key, so "A\B::c" and "A_B::c" keep separate buckets.
 * A denied attempt skips the listener, or throws
 * IntegrationException::rateLimitExceeded() (ED_8151) with `silentOnLimit:
 * false`.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Contract\Resilience\RateLimitDecision;
 * use KaririCode\Contract\Resilience\RateLimiter;
 * use KaririCode\EventDispatcher\Core\EventDispatcher;
 * use KaririCode\EventDispatcher\Core\ListenerProvider;
 * use KaririCode\EventDispatcher\Exception\IntegrationException;
 * use KaririCode\EventDispatcher\Integration\RateLimiterBridge;
 *
 * final class OrderPlaced
 * {
 *     public function __construct(public string $orderId) {}
 * }
 *
 * $spent = new class implements RateLimiter {
 *     public function attempt(string $key, int $cost = 1): RateLimitDecision
 *     {
 *         return $this->peek($key);
 *     }
 *     public function peek(string $key): RateLimitDecision
 *     {
 *         return new class implements RateLimitDecision {
 *             public bool $allowed = false;
 *             public int $limit = 10;
 *             public int $remaining = 0;
 *             public int $retryAfter = 30;
 *             public int $resetAfter = 60;
 *         };
 *     }
 *     public function reset(string $key): void {}
 * };
 * $provider = new ListenerProvider();
 * $dispatcher = new EventDispatcher($provider);
 * $dispatcher->addMiddleware(new RateLimiterBridge($spent, 'mail', silentOnLimit: false));
 * $dispatcher->listen(OrderPlaced::class, 'spl_object_id');
 *
 * try {
 *     $dispatcher->dispatch(new OrderPlaced('A-1001'));
 * } catch (IntegrationException $refused) {
 *     assert($refused->retryAfter === 30);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-005, ADR-011; Spec V4.3.3 §31; kariricode/contract
 * `Resilience\RateLimiter`. ARFA 1.3 P4: the dispatcher depends on the
 * contract, never on a limiter implementation.
 *
 * @see https://www.rfc-editor.org/rfc/rfc6585#section-4
 *
 * @api
 */
final readonly class RateLimiterBridge implements ListenerMiddleware
{
    public function __construct(
        private RateLimiter $rateLimiter,
        private string $keyPrefix = 'evt_listener',
        private int $cost = 1,
        private bool $silentOnLimit = true,
    ) {
        if ($cost < 1) {
            throw MiddlewareException::argumentBelowMinimum(middleware: self::class, argument: 'cost', minimum: 1);
        }
    }

    #[\Override]
    public function process(object $event, string $listener, \Closure $next): void
    {
        $decision = $this->rateLimiter->attempt($this->keyPrefix . ':' . rawurlencode($listener), $this->cost);

        if ($decision->allowed) {
            $next($event);

            return;
        }

        if (!$this->silentOnLimit) {
            throw IntegrationException::rateLimitExceeded($listener, $decision->retryAfter);
        }
    }
}
