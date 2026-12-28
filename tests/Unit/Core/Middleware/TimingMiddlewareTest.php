<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Unit\Core\Middleware;

use KaririCode\EventDispatcher\Exception\EdCode;
use KaririCode\EventDispatcher\Exception\MiddlewareException;
use KaririCode\EventDispatcher\Core\Middleware\TimingMiddleware;
use KaririCode\EventDispatcher\Tests\Fixture\GenericEvent;
use KaririCode\EventDispatcher\ValueObject\ListenerTiming;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class TimingMiddlewareTest extends TestCase
{
    #[Test]
    public function recordsMeasurement(): void
    {
        $middleware = new TimingMiddleware();

        $middleware->process(new GenericEvent(), 'Listener::handle', static function (): void {
            usleep(1000);
        });

        $measurements = $middleware->measurements;
        self::assertCount(1, $measurements);
        self::assertInstanceOf(ListenerTiming::class, $measurements[0]);
        self::assertSame(GenericEvent::class, $measurements[0]->eventClass);
        self::assertSame('Listener::handle', $measurements[0]->listenerName);
        self::assertGreaterThan(0.5, $measurements[0]->durationMs);
    }

    #[Test]
    public function totalDurationMs(): void
    {
        $middleware = new TimingMiddleware();
        $noop = static function (): void {
            usleep(500);
        };

        $middleware->process(new GenericEvent(), 'A', $noop);
        $middleware->process(new GenericEvent(), 'B', $noop);

        self::assertGreaterThan(0.0, $middleware->totalDurationMs);
        self::assertCount(2, $middleware->measurements);
    }

    #[Test]
    public function recordsMeasurementEvenOnException(): void
    {
        $middleware = new TimingMiddleware();

        try {
            $middleware->process(new GenericEvent(), 'Failing', static function (): never {
                throw new \RuntimeException('fail');
            });
        } catch (\RuntimeException) {
        }

        self::assertCount(1, $middleware->measurements);
    }

    #[Test]
    public function reset(): void
    {
        $middleware = new TimingMiddleware();
        $middleware->process(new GenericEvent(), 'A', static function (): void {});

        $middleware->reset();

        self::assertSame([], $middleware->measurements);
        self::assertSame(0.0, $middleware->totalDurationMs);
    }

    /**
     * Regression (4.0.x): measurements grew without bound in workers.
     */
    #[Test]
    public function capacityKeepsMostRecentMeasurementsInOrder(): void
    {
        $middleware = new TimingMiddleware(capacity: 3);

        foreach (['A', 'B', 'C', 'D', 'E'] as $name) {
            $middleware->process(new GenericEvent(), $name, static function (): void {});
        }

        self::assertSame(
            ['C', 'D', 'E'],
            array_map(static fn(ListenerTiming $t): string => $t->listenerName, $middleware->measurements),
        );
    }

    #[Group('fail-closed')]
    #[Test]
    public function rejectsNonPositiveCapacity(): void
    {
        $this->expectException(MiddlewareException::class);
        $this->expectExceptionCode(EdCode::InvalidMiddlewareArgument->value);
        $this->expectExceptionMessage("Invalid 'capacity'");

        new TimingMiddleware(capacity: 0);
    }

    #[Test]
    public function defaultCapacityIsOneThousand(): void
    {
        $middleware = new TimingMiddleware();
        $noop = static function (): void {};

        for ($i = 0; $i < 1001; ++$i) {
            $middleware->process(new GenericEvent(), "L{$i}", $noop);
        }

        self::assertCount(1000, $middleware->measurements);
        self::assertSame('L1', $middleware->measurements[0]->listenerName);
        self::assertSame('L1000', $middleware->measurements[999]->listenerName);
    }

    #[Test]
    public function capacityOfOneKeepsOnlyTheLatest(): void
    {
        $middleware = new TimingMiddleware(capacity: 1);
        $middleware->process(new GenericEvent(), 'A', static function (): void {});
        $middleware->process(new GenericEvent(), 'B', static function (): void {});

        self::assertSame(['B'], array_map(static fn(ListenerTiming $t): string => $t->listenerName, $middleware->measurements));
    }

    #[Test]
    public function resetRestartsTheRingBuffer(): void
    {
        $middleware = new TimingMiddleware(capacity: 2);
        $record = static function (TimingMiddleware $m, string $name): void {
            $m->process(new GenericEvent(), $name, static function (): void {});
        };

        foreach (['A', 'B', 'C'] as $name) {
            $record($middleware, $name);
        }
        $middleware->reset();
        foreach (['D', 'E', 'F'] as $name) {
            $record($middleware, $name);
        }

        self::assertSame(['E', 'F'], array_map(static fn(ListenerTiming $t): string => $t->listenerName, $middleware->measurements));
    }

    #[Test]
    public function durationsArePlausible(): void
    {
        $middleware = new TimingMiddleware();
        $middleware->process(new GenericEvent(), 'A', static function (): void {});

        self::assertGreaterThanOrEqual(0.0, $middleware->measurements[0]->durationMs);
        self::assertLessThan(60_000.0, $middleware->measurements[0]->durationMs);
    }
}
