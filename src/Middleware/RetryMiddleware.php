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
    /** @var \Closure(\Throwable): bool */
    private \Closure $retryable;

    /** @var \Closure(int): void */
    private \Closure $sleep;

    /** @var \Closure(): float */
    private \Closure $random;

    /**
     * @param \Closure(\Throwable): bool|null $retryable decides whether a throwable is retried (default: every throwable)
     * @param \Closure(int): void|null        $sleep     waits the given number of microseconds (default: usleep)
     * @param \Closure(): float|null          $random    returns a float in [0, 1) for jitter (default: mt_rand)
     */
    public function __construct(
        private int $maxAttempts = 3,
        private int $baseDelayMs = 100,
        private float $multiplier = 2.0,
        ?\Closure $retryable = null,
        ?\Closure $sleep = null,
        ?\Closure $random = null,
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

        $this->retryable = $retryable ?? static fn (\Throwable $e): bool => true;
        $this->sleep = $sleep ?? static function (int $microseconds): void {
            usleep($microseconds);
        };
        $this->random = $random ?? static fn (): float => mt_rand() / (mt_getrandmax() + 1);
    }

    public function process(object $event, string $listener, \Closure $next): void
    {
        for ($attempt = 1; ; ++$attempt) {
            try {
                $next($event);

                return;
            } catch (\Throwable $e) {
                if ($attempt >= $this->maxAttempts || !($this->retryable)($e)) {
                    throw $e;
                }

                $this->backoff($attempt);
            }
        }
    }

    private function backoff(int $attempt): void
    {
        $delayMs = $this->baseDelayMs * ($this->multiplier ** ($attempt - 1));
        $jitter = 0.5 + ($this->random)();

        ($this->sleep)((int) round($delayMs * $jitter * 1000));
    }
}
