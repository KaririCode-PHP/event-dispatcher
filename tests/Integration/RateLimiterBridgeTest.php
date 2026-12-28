<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Integration;

use KaririCode\Contract\Resilience\RateLimiter;
use KaririCode\EventDispatcher\Exception\EdCode;
use KaririCode\EventDispatcher\Exception\IntegrationException;
use KaririCode\EventDispatcher\Exception\MiddlewareException;
use KaririCode\EventDispatcher\Integration\RateLimiterBridge;
use KaririCode\EventDispatcher\Tests\Fixture\FakeRateLimiter;
use KaririCode\EventDispatcher\Tests\Fixture\GenericEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(RateLimiterBridge::class)]
final class RateLimiterBridgeTest extends TestCase
{
    #[Test]
    public function allowsWhenWithinLimit(): void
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

    #[Group('fail-closed')]
    #[Test]
    public function skipsSilentlyWhenLimitExceeded(): void
    {
        $called = false;

        (new RateLimiterBridge(new FakeRateLimiter(allowed: false), silentOnLimit: true))
            ->process(new GenericEvent(), 'L', static function () use (&$called): void {
                $called = true;
            });

        self::assertFalse($called);
    }

    #[Test]
    public function defaultsAreCostOneAndSilentOnLimit(): void
    {
        $limiter = new FakeRateLimiter(allowed: false);
        $called = false;

        (new RateLimiterBridge($limiter))->process(new GenericEvent(), 'L', static function () use (&$called): void {
            $called = true;
        });

        self::assertFalse($called);
        self::assertSame(1, $limiter->attempts[0][1]);
    }

    #[Test]
    public function customKeyPrefixAndCost(): void
    {
        $limiter = new FakeRateLimiter(allowed: true);

        (new RateLimiterBridge($limiter, keyPrefix: 'dispatch', cost: 5))->process(new GenericEvent(), 'Handler', static function (): void {});

        self::assertSame('dispatch:Handler', $limiter->attempts[0][0]);
        self::assertSame(5, $limiter->attempts[0][1]);
    }

    #[Group('fail-closed')]
    #[Test]
    public function deniedAndNotSilentThrowsWithTheRetryAfterOfTheDecision(): void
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

    #[Test]
    public function allowedCallRunsTheListenerEvenWhenNotSilent(): void
    {
        $called = false;

        (new RateLimiterBridge(new FakeRateLimiter(allowed: true), silentOnLimit: false))
            ->process(new GenericEvent(), 'L', static function () use (&$called): void {
                $called = true;
            });

        self::assertTrue($called);
    }

    #[Test]
    public function distinctListenersNeverShareABucket(): void
    {
        $limiter = new FakeRateLimiter(allowed: true);
        $bridge = new RateLimiterBridge($limiter);

        $bridge->process(new GenericEvent(), 'A\\B::c', static function (): void {});
        $bridge->process(new GenericEvent(), 'A_B::c', static function (): void {});

        self::assertNotSame($limiter->attempts[0][0], $limiter->attempts[1][0]);
    }

    #[Group('fail-closed')]
    #[Test]
    public function aFailingLimiterStopsTheListener(): void
    {
        $limiter = $this->createStub(RateLimiter::class);
        $limiter->method('attempt')->willThrowException(new \RuntimeException('limiter store is down'));
        $called = false;

        try {
            (new RateLimiterBridge($limiter))->process(new GenericEvent(), 'L', static function () use (&$called): void {
                $called = true;
            });
            self::fail('Expected the failure of the limiter');
        } catch (\RuntimeException $e) {
            self::assertSame('limiter store is down', $e->getMessage());
        }

        self::assertFalse($called, 'a limit that cannot be checked must not be taken as granted');
    }

    #[Group('fail-closed')]
    #[Test]
    public function rejectsNonPositiveCost(): void
    {
        $this->expectException(MiddlewareException::class);
        $this->expectExceptionMessage("Invalid 'cost'");

        new RateLimiterBridge(new FakeRateLimiter(allowed: true), cost: 0);
    }

    #[Test]
    public function aCostOfOneIsAccepted(): void
    {
        $limiter = new FakeRateLimiter(allowed: true);

        (new RateLimiterBridge($limiter, cost: 1))->process(new GenericEvent(), 'L', static function (): void {});

        self::assertSame(1, $limiter->attempts[0][1]);
    }
}
