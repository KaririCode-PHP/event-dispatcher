<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Middleware;

use KaririCode\EventDispatcher\Contract\ListenerMiddleware;
use KaririCode\EventDispatcher\Exception\MiddlewareException;

/**
 * Retries a failing listener with exponential backoff and jitter.
 *
 * `$maxAttempts` counts every invocation (1 = no retry). The delay
 * before retry n is baseDelayMs × multiplier^(n-1), scaled by a jitter
 * factor 0.5 + random() in [0.5, 1.5). Once attempts are exhausted — or
 * the predicate rejects the throwable — the original throwable
 * propagates (PSR-14).
 *
 * Collaborators are injectable:
 *   - `$sleep(int $microseconds)` defaults to usleep(), which blocks the
 *     worker; pass a coroutine- or fiber-aware sleep under Swoole or an
 *     event loop;
 *   - `$random()` must return a float in [0, 1); it defaults to mt_rand().
 *
 * The listener runs again with the same event, so it must be idempotent.
 * Options are validated on construction: before 4.1.0 a maxAttempts of 0
 * silently skipped the listener.
 *
 * ARFA 1.3 P3 (Adaptive Context Awareness). Spec V4.0: Fail Fast,
 * dependency inversion for time and randomness.
 *
 * @see https://aws.amazon.com/builders-library/timeouts-retries-and-backoff-with-jitter/
 *
 * @package KaririCode\EventDispatcher\Middleware
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @license MIT
 * @since   4.0.0
 */
final readonly class RetryMiddleware implements ListenerMiddleware
{
    /**
     * @param \Closure(\Throwable): bool|null $retryable decides whether a throwable is retried (default: every throwable)
     * @param \Closure(int): void|null        $sleep     waits the given number of microseconds (default: usleep)
     * @param \Closure(): float|null          $random    returns a float in [0, 1) for jitter (default: mt_rand)
     */
    public function __construct(
        private int $maxAttempts = 3,
        private int $baseDelayMs = 100,
        private float $multiplier = 2.0,
        private ?\Closure $retryable = null,
        private ?\Closure $sleep = null,
        private ?\Closure $random = null,
    ) {
        if ($maxAttempts < 1) {
            throw MiddlewareException::invalidArgument(self::class, 'maxAttempts', $maxAttempts, '>= 1');
        }
        if ($baseDelayMs < 0) {
            throw MiddlewareException::invalidArgument(self::class, 'baseDelayMs', $baseDelayMs, '>= 0');
        }
        if ($multiplier < 1.0) {
            throw MiddlewareException::invalidArgument(self::class, 'multiplier', $multiplier, '>= 1.0');
        }
    }

    public function process(object $event, string $listener, \Closure $next): void
    {
        for ($attempt = 1; ; ++$attempt) {
            try {
                $next($event);

                return;
            } catch (\Throwable $e) {
                if ($attempt >= $this->maxAttempts || !$this->isRetryable($e)) {
                    throw $e;
                }

                $this->backoff($attempt);
            }
        }
    }

    private function isRetryable(\Throwable $error): bool
    {
        return $this->retryable === null || ($this->retryable)($error);
    }

    private function backoff(int $attempt): void
    {
        $delayMs = (float) $this->baseDelayMs * $this->multiplier ** (float) ($attempt - 1);
        $jitter = 0.5 + ($this->random === null ? (float) mt_rand() / (float) (mt_getrandmax() + 1) : ($this->random)());
        $microseconds = (int) round($delayMs * $jitter * 1000.0);

        if ($this->sleep === null) {
            usleep($microseconds);

            return;
        }

        ($this->sleep)($microseconds);
    }
}
