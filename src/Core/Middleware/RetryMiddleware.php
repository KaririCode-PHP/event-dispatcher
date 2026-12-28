<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Core\Middleware;

use KaririCode\EventDispatcher\Contract\ListenerMiddleware;
use KaririCode\EventDispatcher\Exception\MiddlewareException;

/**
 * Listener middleware that calls a failing listener again, with
 * exponential backoff and jitter, until it succeeds or the attempts run
 * out.
 *
 * `maxAttempts` counts every invocation (1 means no retry). The delay before
 * retry n is baseDelayMs × multiplier^(n-1), scaled by a jitter factor of
 * 0.5 + random(), in [0.5, 1.5). The collaborators are optional: `sleep`
 * (microseconds) defaults to usleep(), which blocks the worker, so pass a
 * fiber- or coroutine-aware sleep under an event loop; `random` returns a
 * float in [0, 1) and defaults to mt_rand(); `retryable` decides which
 * throwables are retried and defaults to all.
 *
 * Preconditions: maxAttempts ≥ 1, baseDelayMs ≥ 0, multiplier ≥ 1.0
 * (MiddlewareException ED_8130); the listener is idempotent, since it runs
 * again with the same event.
 *
 * Thread-safety: immutable; one instance serves every dispatch.
 *
 * Side effects: sleeps between attempts. Once the attempts are spent, or
 * the predicate rejects the throwable, the original throwable propagates
 * (PSR-14).
 *
 * Example:
 *
 * ```php
 * use KaririCode\EventDispatcher\Core\EventDispatcher;
 * use KaririCode\EventDispatcher\Core\ListenerProvider;
 * use KaririCode\EventDispatcher\Core\Middleware\RetryMiddleware;
 *
 * final class OrderPlaced
 * {
 *     public function __construct(public string $orderId) {}
 * }
 *
 * $calls = 0;
 * $provider = new ListenerProvider();
 * $dispatcher = new EventDispatcher($provider);
 * $dispatcher->addMiddleware(new RetryMiddleware(maxAttempts: 3, baseDelayMs: 1));
 * $dispatcher->listen(OrderPlaced::class, static function () use (&$calls): void {
 *     if (++$calls < 3) {
 *         throw new RuntimeException('gateway timeout');
 *     }
 * });
 *
 * $dispatcher->dispatch(new OrderPlaced('A-1001'));
 *
 * assert($calls === 3);
 * ```
 *
 * References: ADR-002; Spec V4.3.3 §8, §28 (Fail Fast). ARFA 1.3 P1: the
 * same event instance is retried.
 *
 * @see https://aws.amazon.com/builders-library/timeouts-retries-and-backoff-with-jitter/
 *
 * @api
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
            throw MiddlewareException::argumentBelowMinimum(middleware: self::class, argument: 'maxAttempts', minimum: 1);
        }
        if ($baseDelayMs < 0) {
            throw MiddlewareException::argumentBelowMinimum(middleware: self::class, argument: 'baseDelayMs', minimum: 0);
        }
        if ($multiplier < 1.0) {
            throw MiddlewareException::argumentBelowMinimum(middleware: self::class, argument: 'multiplier', minimum: 1.0);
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
