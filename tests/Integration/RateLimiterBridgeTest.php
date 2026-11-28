<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Integration;

use KaririCode\EventDispatcher\Exception\EdCode;
use KaririCode\EventDispatcher\Exception\IntegrationException;
use KaririCode\EventDispatcher\Exception\MiddlewareException;
use KaririCode\EventDispatcher\Integration\RateLimiterBridge;
use KaririCode\EventDispatcher\Tests\Fixtures\FakeRateLimiter;
use KaririCode\EventDispatcher\Tests\Fixtures\GenericEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RateLimiterBridge::class)]
final class RateLimiterBridgeTest extends TestCase
{
    public function testAllowsWhenWithinLimit(): void
    {
        $limiter = new FakeRateLimiter(allowed: true);
        $bridge = new RateLimiterBridge(rateLimiter: $limiter);

        $called = false;
        $bridge->process(new GenericEvent(), 'App\\Listener\\SendEmail::__invoke', static function () use (&$called): void {
            $called = true;
        });

        self::assertTrue($called);
        self::assertCount(1, $limiter->attempts);
        self::assertSame('evt_listener:' . rawurlencode('App\\Listener\\SendEmail::__invoke'), $limiter->attempts[0][0]);
    }

    public function testSkipsSilentlyWhenLimitExceeded(): void
    {
        $called = false;

        (new RateLimiterBridge(new FakeRateLimiter(allowed: false), silentOnLimit: true))
            ->process(new GenericEvent(), 'L', static function () use (&$called): void {
                $called = true;
            });

        self::assertFalse($called);
    }

    public function testDefaultsAreCostOneAndSilentOnLimit(): void
    {
        $limiter = new FakeRateLimiter(allowed: false);
        $called = false;

        (new RateLimiterBridge($limiter))->process(new GenericEvent(), 'L', static function () use (&$called): void {
            $called = true;
        });

        self::assertFalse($called);
        self::assertSame(1, $limiter->attempts[0][1]);
    }

    public function testCustomKeyPrefixAndCost(): void
    {
        $limiter = new FakeRateLimiter(allowed: true);

        (new RateLimiterBridge($limiter, keyPrefix: 'dispatch', cost: 5))->process(new GenericEvent(), 'Handler', static function (): void {});

        self::assertSame('dispatch:Handler', $limiter->attempts[0][0]);
        self::assertSame(5, $limiter->attempts[0][1]);
    }

    public function testDeniedAndNotSilentThrowsWithTheRetryAfterOfTheDecision(): void
    {
        $bridge = new RateLimiterBridge(new FakeRateLimiter(allowed: false, retryAfter: 37), silentOnLimit: false);

        try {
            $bridge->process(new GenericEvent(), 'L', static function (): void {});
            self::fail('Expected IntegrationException');
        } catch (IntegrationException $e) {
            self::assertSame(EdCode::RateLimitExceeded->value, $e->getCode());
            self::assertStringContainsString('retry after 37s', $e->getMessage());
        }
    }

    public function testAllowedCallRunsTheListenerEvenWhenNotSilent(): void
    {
        $called = false;

        (new RateLimiterBridge(new FakeRateLimiter(allowed: true), silentOnLimit: false))
            ->process(new GenericEvent(), 'L', static function () use (&$called): void {
                $called = true;
            });

        self::assertTrue($called);
    }

    public function testDistinctListenersNeverShareABucket(): void
    {
        $limiter = new FakeRateLimiter(allowed: true);
        $bridge = new RateLimiterBridge($limiter);

        $bridge->process(new GenericEvent(), 'A\\B::c', static function (): void {});
        $bridge->process(new GenericEvent(), 'A_B::c', static function (): void {});

        self::assertNotSame($limiter->attempts[0][0], $limiter->attempts[1][0]);
    }

    public function testRejectsNonPositiveCost(): void
    {
        $this->expectException(MiddlewareException::class);

        new RateLimiterBridge(new FakeRateLimiter(allowed: true), cost: 0);
    }

    public function testACostOfOneIsAccepted(): void
    {
        $limiter = new FakeRateLimiter(allowed: true);

        (new RateLimiterBridge($limiter, cost: 1))->process(new GenericEvent(), 'L', static function (): void {});

        self::assertSame(1, $limiter->attempts[0][1]);
    }
}
