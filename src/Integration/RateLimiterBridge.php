<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Integration;

use KaririCode\EventDispatcher\Contract\ListenerMiddleware;
use KaririCode\EventDispatcher\Exception\IntegrationException;
use KaririCode\EventDispatcher\Exception\MiddlewareException;

/**
 * Per-listener rate limiting delegated to kariricode/rate-limiter.
 *
 * Before each invocation the bridge calls
 * `$rateLimiter->attempt("{keyPrefix}:{listener}", $cost)` and reads
 * `allowed` (bool) and `retryAfter` (int seconds) from the result — the
 * shape of KaririCode\RateLimiter's RateLimitResult. The dependency is
 * duck-typed: the limiter is validated on construction and each result
 * is validated before use.
 *
 * The listener name is URL-encoded in the key, which keeps distinct
 * listeners on distinct buckets (the 4.0.x sanitiser mapped both
 * "A\B::c" and "A_B::c" to the same key).
 *
 * Denied: the listener is skipped (default) or, with
 * `silentOnLimit: false`, IntegrationException::rateLimitExceeded()
 * (8151) is thrown.
 *
 * ARFA 1.3 P3 (Adaptive Context Awareness). Spec V4.0: integration
 * without duplication, Fail Fast.
 *
 * @see https://www.rfc-editor.org/rfc/rfc6585#section-4
 *
 * @package KaririCode\EventDispatcher\Integration
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @license MIT
 * @since   4.0.0
 */
final readonly class RateLimiterBridge implements ListenerMiddleware
{
    public function __construct(
        private object $rateLimiter,
        private string $keyPrefix = 'evt_listener',
        private int $cost = 1,
        private bool $silentOnLimit = true,
    ) {
        if (!method_exists($rateLimiter, 'attempt')) {
            throw IntegrationException::incompatibleCollaborator(
                self::class,
                'rate limiter',
                'attempt(string $key, int $cost)',
            );
        }
        if ($cost < 1) {
            throw MiddlewareException::invalidArgument(self::class, 'cost', $cost, '>= 1');
        }
    }

    public function process(object $event, string $listener, \Closure $next): void
    {
        $limiter = $this->rateLimiter;
        assert(method_exists($limiter, 'attempt'), 'validated in the constructor');

        $result = $limiter->attempt($this->keyPrefix . ':' . rawurlencode($listener), $this->cost);

        if (!is_object($result) || !isset($result->allowed) || !is_bool($result->allowed)) {
            throw IntegrationException::unexpectedResult(self::class, 'an object with bool $allowed');
        }

        if ($result->allowed) {
            $next($event);

            return;
        }

        if ($this->silentOnLimit) {
            return;
        }

        $retryAfter = isset($result->retryAfter) && is_int($result->retryAfter) ? $result->retryAfter : 0;

        throw IntegrationException::rateLimitExceeded($listener, $retryAfter);
    }
}
