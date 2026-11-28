<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Integration;

use KaririCode\EventDispatcher\Exception\IntegrationException;
use KaririCode\EventDispatcher\Exception\MiddlewareException;
use KaririCode\EventDispatcher\Integration\RateLimiterBridge;
use KaririCode\EventDispatcher\Tests\Fixtures\GenericEvent;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RateLimiterBridgeTest extends TestCase
{
    /**
     * Simulates KaririCode\Contract\RateLimiter\RateLimiter.
     */
    private function createMockRateLimiter(bool $allowed, int $remaining = 99): object
    {
        return new class ($allowed, $remaining) {
            /** @var list<array{string, int}> */
            public array $attempts = [];

            public function __construct(
                private readonly bool $allowed,
                private readonly int $remaining,
            ) {
            }

            public function attempt(string $key, int $cost = 1): object
            {
                $this->attempts[] = [$key, $cost];

                return new readonly class ($this->allowed, $this->remaining) {
                    public function __construct(
                        public bool $allowed,
                        public int $remaining,
                        public int $retryAfter = 0,
                    ) {
                    }
                };
            }
        };
    }

    public function testAllowsWhenWithinLimit(): void
    {
        $limiter = $this->createMockRateLimiter(allowed: true);
        $bridge = new RateLimiterBridge(rateLimiter: $limiter);

        $called = false;
        $bridge->process(
            new GenericEvent(),
            'App\\Listener\\SendEmail::__invoke',
            static function () use (&$called): void {
                $called = true;
            },
        );

        self::assertTrue($called);
        self::assertCount(1, $limiter->attempts);
        self::assertSame('evt_listener:' . rawurlencode('App\\Listener\\SendEmail::__invoke'), $limiter->attempts[0][0]);
    }

    public function testSkipsSilentlyWhenLimitExceeded(): void
    {
        $limiter = $this->createMockRateLimiter(allowed: false);
        $bridge = new RateLimiterBridge(rateLimiter: $limiter, silentOnLimit: true);

        $called = false;
        $bridge->process(
            new GenericEvent(),
            'MyListener',
            static function () use (&$called): void {
                $called = true;
            },
        );

        self::assertFalse($called);
    }

    public function testThrowsWhenLimitExceededAndNotSilent(): void
    {
        $limiter = $this->createMockRateLimiter(allowed: false);
        $bridge = new RateLimiterBridge(rateLimiter: $limiter, silentOnLimit: false);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Rate limit exceeded for listener [MyListener]');

        $bridge->process(
            new GenericEvent(),
            'MyListener',
            static function (): void {
            },
        );
    }

    public function testCustomKeyPrefixAndCost(): void
    {
        $limiter = $this->createMockRateLimiter(allowed: true);
        $bridge = new RateLimiterBridge(
            rateLimiter: $limiter,
            keyPrefix: 'dispatch',
            cost: 5,
        );

        $bridge->process(new GenericEvent(), 'Handler', static function (): void {
        });

        self::assertSame('dispatch:Handler', $limiter->attempts[0][0]);
        self::assertSame(5, $limiter->attempts[0][1]);
    }

    public function testDeniedAndNotSilentThrowsDomainExceptionWithRetryAfter(): void
    {
        $bridge = new RateLimiterBridge($this->createMockRateLimiter(allowed: false), silentOnLimit: false);

        try {
            $bridge->process(new GenericEvent(), 'L::h', static function (): void {
            });
            self::fail('Expected IntegrationException');
        } catch (IntegrationException $e) {
            self::assertSame(IntegrationException::RATE_LIMIT_EXCEEDED, $e->getCode());
        }
    }

    /**
     * Regression (4.0.x): the key sanitiser mapped "A\B::c" and "A_B::c" to
     * the same bucket.
     */
    public function testDistinctListenersNeverShareABucket(): void
    {
        $limiter = $this->createMockRateLimiter(allowed: true);
        $bridge = new RateLimiterBridge($limiter);

        $bridge->process(new GenericEvent(), 'A\\B::c', static function (): void {
        });
        $bridge->process(new GenericEvent(), 'A_B::c', static function (): void {
        });

        self::assertNotSame($limiter->attempts[0][0], $limiter->attempts[1][0]);
    }

    public function testLimiterWithoutAttemptFailsFast(): void
    {
        $this->expectException(IntegrationException::class);
        $this->expectExceptionCode(IntegrationException::INCOMPATIBLE_COLLABORATOR);

        new RateLimiterBridge(new \stdClass());
    }

    public function testUnexpectedResultShapeIsReported(): void
    {
        $limiter = new class () {
            public function attempt(string $key, int $cost = 1): mixed
            {
                return true;
            }
        };

        $this->expectException(IntegrationException::class);
        $this->expectExceptionCode(IntegrationException::UNEXPECTED_RESULT);

        (new RateLimiterBridge($limiter))->process(new GenericEvent(), 'L', static function (): void {
        });
    }

    public function testRejectsNonPositiveCost(): void
    {
        $this->expectException(MiddlewareException::class);

        new RateLimiterBridge($this->createMockRateLimiter(allowed: true), cost: 0);
    }

    public function testDefaultsAreCostOneAndSilentOnLimit(): void
    {
        $limiter = $this->createMockRateLimiter(allowed: false);
        $called = false;

        (new RateLimiterBridge($limiter))->process(new GenericEvent(), 'L', static function () use (&$called): void {
            $called = true;
        });

        self::assertFalse($called);
        self::assertSame(1, $limiter->attempts[0][1]);
    }

    public function testAllowedCallRunsTheListenerEvenWhenNotSilent(): void
    {
        $called = false;

        (new RateLimiterBridge($this->createMockRateLimiter(allowed: true), silentOnLimit: false))
            ->process(new GenericEvent(), 'L', static function () use (&$called): void {
                $called = true;
            });

        self::assertTrue($called);
    }

    public function testRetryAfterFromTheResultReachesTheException(): void
    {
        $limiter = new class () {
            public function attempt(string $key, int $cost = 1): object
            {
                return new class () {
                    public bool $allowed = false;
                    public int $retryAfter = 37;
                };
            }
        };

        $this->expectException(IntegrationException::class);
        $this->expectExceptionMessage('retry after 37s');

        (new RateLimiterBridge($limiter, silentOnLimit: false))->process(new GenericEvent(), 'L', static function (): void {
        });
    }

    public function testMissingRetryAfterDefaultsToZero(): void
    {
        $limiter = new class () {
            public function attempt(string $key, int $cost = 1): object
            {
                return new class () {
                    public bool $allowed = false;
                };
            }
        };

        $this->expectException(IntegrationException::class);
        $this->expectExceptionMessage('retry after 0s');

        (new RateLimiterBridge($limiter, silentOnLimit: false))->process(new GenericEvent(), 'L', static function (): void {
        });
    }

    /**
     * @return iterable<string, array{object}>
     */
    public static function malformedResults(): iterable
    {
        yield 'no allowed property' => [new class () {
            public int $retryAfter = 1;
        }];
        yield 'allowed is not a bool' => [new class () {
            public string $allowed = 'yes';
        }];
    }

    #[DataProvider('malformedResults')]
    public function testMalformedResultIsReported(object $result): void
    {
        $limiter = new class ($result) {
            public function __construct(private readonly object $result)
            {
            }

            public function attempt(string $key, int $cost = 1): object
            {
                return $this->result;
            }
        };

        $this->expectException(IntegrationException::class);
        $this->expectExceptionCode(IntegrationException::UNEXPECTED_RESULT);

        (new RateLimiterBridge($limiter))->process(new GenericEvent(), 'L', static function (): void {
        });
    }
}
