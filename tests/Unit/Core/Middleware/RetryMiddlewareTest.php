<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Unit\Core\Middleware;

use KaririCode\EventDispatcher\Exception\EdCode;
use KaririCode\EventDispatcher\Exception\MiddlewareException;
use KaririCode\EventDispatcher\Core\Middleware\RetryMiddleware;
use KaririCode\EventDispatcher\Tests\Fixture\GenericEvent;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RetryMiddlewareTest extends TestCase
{
    #[Test]
    public function succeedsOnFirstAttemptWithoutRetry(): void
    {
        $calls = 0;
        $middleware = new RetryMiddleware(maxAttempts: 3, baseDelayMs: 0);

        $middleware->process(new GenericEvent(), 'L', static function () use (&$calls): void {
            ++$calls;
        });

        self::assertSame(1, $calls);
    }

    #[Test]
    public function retriesOnTransientFailure(): void
    {
        $calls = 0;
        $middleware = new RetryMiddleware(maxAttempts: 3, baseDelayMs: 0);

        $middleware->process(new GenericEvent(), 'L', static function () use (&$calls): void {
            ++$calls;
            if ($calls < 3) {
                throw new \RuntimeException("fail #{$calls}");
            }
        });

        self::assertSame(3, $calls);
    }

    #[Test]
    public function throwsAfterMaxAttemptsExhausted(): void
    {
        $middleware = new RetryMiddleware(maxAttempts: 2, baseDelayMs: 0);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('always fails');

        $middleware->process(new GenericEvent(), 'L', static function (): void {
            throw new \RuntimeException('always fails');
        });
    }

    #[Test]
    public function customPredicateSkipsNonRetryable(): void
    {
        $middleware = new RetryMiddleware(
            maxAttempts: 3,
            baseDelayMs: 0,
            retryable: static fn(\Throwable $e): bool => $e instanceof \RuntimeException,
        );

        $this->expectException(\LogicException::class);

        $middleware->process(new GenericEvent(), 'L', static function (): void {
            throw new \LogicException('not retryable');
        });
    }

    #[Test]
    public function exactAttemptCount(): void
    {
        $attempts = 0;
        $middleware = new RetryMiddleware(maxAttempts: 5, baseDelayMs: 0);

        try {
            $middleware->process(new GenericEvent(), 'L', static function () use (&$attempts): void {
                ++$attempts;
                throw new \RuntimeException('fail');
            });
        } catch (\RuntimeException) {
        }

        self::assertSame(5, $attempts);
    }

    /**
     * @return iterable<string, array{int, int, float, string}>
     */
    public static function invalidOptions(): iterable
    {
        yield 'zero attempts (4.0.x skipped the listener silently)' => [0, 100, 2.0, "Invalid 'maxAttempts' for '" . RetryMiddleware::class . "': expected >= 1"];
        yield 'negative delay' => [3, -1, 2.0, "Invalid 'baseDelayMs' for '" . RetryMiddleware::class . "': expected >= 0"];
        yield 'shrinking multiplier' => [3, 100, 0.5, "Invalid 'multiplier' for '" . RetryMiddleware::class . "': expected >= 1.0"];
    }

    #[DataProvider('invalidOptions')]
    #[Group('fail-closed')]
    #[Test]
    public function rejectsInvalidOptions(int $maxAttempts, int $baseDelayMs, float $multiplier, string $message): void
    {
        $this->expectException(MiddlewareException::class);
        $this->expectExceptionCode(EdCode::InvalidMiddlewareArgument->value);
        $this->expectExceptionMessage($message);

        new RetryMiddleware($maxAttempts, $baseDelayMs, $multiplier);
    }

    #[Test]
    public function singleAttemptMeansNoRetry(): void
    {
        $calls = 0;
        $middleware = new RetryMiddleware(maxAttempts: 1, baseDelayMs: 0);

        try {
            $middleware->process(new GenericEvent(), 'L', static function () use (&$calls): never {
                ++$calls;
                throw new \RuntimeException('fail');
            });
        } catch (\RuntimeException) {
        }

        self::assertSame(1, $calls);
    }

    #[Test]
    public function defaultScheduleIsThreeAttemptsWithExponentialBackoff(): void
    {
        $sleeps = [];
        $calls = 0;
        $middleware = new RetryMiddleware(
            sleep: static function (int $microseconds) use (&$sleeps): void {
                $sleeps[] = $microseconds;
            },
            random: static fn(): float => 0.0,          // jitter factor 0.5
        );

        try {
            $middleware->process(new GenericEvent(), 'L', static function () use (&$calls): never {
                ++$calls;
                throw new \RuntimeException('down');
            });
            self::fail('Expected the last failure to propagate');
        } catch (\RuntimeException $e) {
            self::assertSame('down', $e->getMessage());
        }

        self::assertSame(3, $calls);
        self::assertSame([50_000, 100_000], $sleeps);   // 100 ms × 2^(n-1) × 0.5
    }

    #[Test]
    public function jitterScalesTheDelay(): void
    {
        $sleeps = [];
        $middleware = new RetryMiddleware(
            maxAttempts: 2,
            baseDelayMs: 40,
            multiplier: 3.0,
            sleep: static function (int $microseconds) use (&$sleeps): void {
                $sleeps[] = $microseconds;
            },
            random: static fn(): float => 0.75,         // jitter factor 1.25
        );

        try {
            $middleware->process(new GenericEvent(), 'L', static function (): never {
                throw new \RuntimeException('down');
            });
        } catch (\RuntimeException) {
        }

        self::assertSame([50_000], $sleeps);              // 40 ms × 1.25
    }

    #[Test]
    public function multiplierOfOneGivesConstantDelays(): void
    {
        $sleeps = [];
        $middleware = new RetryMiddleware(
            maxAttempts: 3,
            baseDelayMs: 10,
            multiplier: 1.0,
            sleep: static function (int $microseconds) use (&$sleeps): void {
                $sleeps[] = $microseconds;
            },
            random: static fn(): float => 0.5,
        );

        try {
            $middleware->process(new GenericEvent(), 'L', static function (): never {
                throw new \RuntimeException('down');
            });
        } catch (\RuntimeException) {
        }

        self::assertSame([10_000, 10_000], $sleeps);
    }

    #[Test]
    public function defaultJitterStaysWithinHalfToOneAndAHalf(): void
    {
        $sleeps = [];
        $middleware = new RetryMiddleware(
            maxAttempts: 30,
            baseDelayMs: 100,
            multiplier: 1.0,
            sleep: static function (int $microseconds) use (&$sleeps): void {
                $sleeps[] = $microseconds;
            },
        );

        try {
            $middleware->process(new GenericEvent(), 'L', static function (): never {
                throw new \RuntimeException('down');
            });
        } catch (\RuntimeException) {
        }

        self::assertCount(29, $sleeps);
        foreach ($sleeps as $microseconds) {
            self::assertGreaterThanOrEqual(50_000, $microseconds);
            self::assertLessThanOrEqual(150_000, $microseconds);
        }
    }

    #[Test]
    public function rejectedThrowableIsNeitherRetriedNorDelayed(): void
    {
        $calls = 0;
        $sleeps = 0;
        $middleware = new RetryMiddleware(
            retryable: static fn(\Throwable $e): bool => !$e instanceof \LogicException,
            sleep: static function () use (&$sleeps): void {
                ++$sleeps;
            },
        );

        try {
            $middleware->process(new GenericEvent(), 'L', static function () use (&$calls): never {
                ++$calls;
                throw new \LogicException('permanent');
            });
        } catch (\LogicException) {
        }

        self::assertSame(1, $calls);
        self::assertSame(0, $sleeps);
    }

    /**
     * The default sleep really waits: usleep() never returns before the
     * requested time, so only the lower bound is asserted (not flaky).
     */
    #[Test]
    public function defaultSleepActuallyWaits(): void
    {
        $middleware = new RetryMiddleware(maxAttempts: 2, baseDelayMs: 20, random: static fn(): float => 0.0);
        $start = hrtime(true);

        try {
            $middleware->process(new GenericEvent(), 'L', static function (): never {
                throw new \RuntimeException('down');
            });
        } catch (\RuntimeException) {
        }

        self::assertGreaterThanOrEqual(10.0, (hrtime(true) - $start) / 1e6);   // 20 ms × 0.5
    }
}
