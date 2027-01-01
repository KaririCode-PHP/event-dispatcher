<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Integration;

use KaririCode\EventDispatcher\Exception\EdCode;
use KaririCode\EventDispatcher\Exception\IntegrationException;
use KaririCode\EventDispatcher\Exception\MiddlewareException;
use KaririCode\EventDispatcher\Exception\UnexpectedResultException;
use KaririCode\EventDispatcher\Integration\ObservabilityBridge;
use KaririCode\EventDispatcher\Tests\Fixture\GenericEvent;
use KaririCode\EventDispatcher\Tests\Fixture\RecordingTelemetry;
use KaririCode\EventDispatcher\Tests\Fixture\SpanStatus;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The mocks mirror the ecosystem tracing contract (Contract V3 /
 * Observability V3.1 / OpenTelemetry): spans end themselves via end().
 */
final class ObservabilityBridgeTest extends TestCase
{
    private function tracer(): object
    {
        return new class {
            /** @var list<object> */
            public array $spans = [];

            /** @param array<string, mixed> $attributes */
            public function startSpan(string $name, array $attributes = []): object
            {
                $span = new class ($name, $attributes) {
                    public bool $ended = false;
                    public ?string $status = null;
                    public string $statusMessage = '';
                    public ?\Throwable $recorded = null;

                    /** @param array<string, mixed> $attributes */
                    public function __construct(public readonly string $name, public readonly array $attributes) {}

                    public function setStatus(string $code, string $description = ''): void
                    {
                        $this->status = $code;
                        $this->statusMessage = $description;
                    }

                    public function recordException(\Throwable $e): void
                    {
                        $this->recorded = $e;
                    }

                    public function end(): void
                    {
                        $this->ended = true;
                    }
                };
                $this->spans[] = $span;

                return $span;
            }
        };
    }

    private function metrics(): object
    {
        return new class {
            /** @var list<array{string, array<string, string>}> */
            public array $increments = [];
            /** @var list<array{string, float, array<string, string>}> */
            public array $histograms = [];

            /** @param array<string, string> $labels */
            public function increment(string $name, array $labels = []): void
            {
                $this->increments[] = [$name, $labels];
            }

            /** @param array<string, string> $labels */
            public function histogram(string $name, float $value, array $labels = []): void
            {
                $this->histograms[] = [$name, $value, $labels];
            }
        };
    }

    #[Test]
    public function successfulListenerEndsSpanWithOkStatusAndRecordsMetrics(): void
    {
        $tracer = $this->tracer();
        $metrics = $this->metrics();
        $bridge = new ObservabilityBridge(tracer: $tracer, metrics: $metrics);

        $bridge->process(new GenericEvent(), 'App\\Listener\\Handler::__invoke', static function (): void {});

        self::assertCount(1, $tracer->spans);
        $span = $tracer->spans[0];
        self::assertSame('event.listener', $span->name, 'span names must stay low-cardinality');
        self::assertSame(GenericEvent::class, $span->attributes['event.class']);
        self::assertSame('App\\Listener\\Handler::__invoke', $span->attributes['listener.name']);
        self::assertTrue($span->ended);
        self::assertSame('ok', $span->status);

        self::assertSame(['event.listener.invocations'], array_column($metrics->increments, 0));
        self::assertSame('event.listener.duration', $metrics->histograms[0][0]);
        self::assertGreaterThanOrEqual(0.0, $metrics->histograms[0][1]);
        self::assertSame(['event' => GenericEvent::class, 'listener' => 'App\\Listener\\Handler::__invoke'], $metrics->histograms[0][2]);
    }

    /**
     * Regression (4.0.x): the bridge called $tracer->endSpan(), which the
     * ecosystem tracer does not have, so every traced listener crashed.
     */
    #[Test]
    public function failingListenerRecordsExceptionEndsSpanAndRethrows(): void
    {
        $tracer = $this->tracer();
        $metrics = $this->metrics();
        $bridge = new ObservabilityBridge(tracer: $tracer, metrics: $metrics);
        $failure = new \RuntimeException('fail');

        try {
            $bridge->process(new GenericEvent(), 'FailingListener', static function () use ($failure): never {
                throw $failure;
            });
            self::fail('Expected the listener exception to propagate');
        } catch (\RuntimeException $e) {
            self::assertSame($failure, $e);
        }

        $span = $tracer->spans[0];
        self::assertTrue($span->ended);
        self::assertSame('error', $span->status);
        self::assertSame('fail', $span->statusMessage);
        self::assertSame($failure, $span->recorded);
        self::assertContains('event.listener.errors', array_column($metrics->increments, 0));
    }

    #[Test]
    public function theTracerAndMetricsOfKaririCodeObservabilityAreAcceptedAsTheyAre(): void
    {
        $telemetry = new RecordingTelemetry();
        $bridge = new ObservabilityBridge(tracer: $telemetry, metrics: $telemetry);
        $failure = new \RuntimeException('mail server down');

        $bridge->process(new GenericEvent(), 'Sends', static function (): void {});

        try {
            $bridge->process(new GenericEvent(), 'Fails', static fn(): never => throw $failure);
            self::fail('the failure of the listener is not hidden');
        } catch (\RuntimeException $thrown) {
            self::assertSame($failure, $thrown);
        }

        [$sent, $failed] = $telemetry->spans;
        self::assertSame(['event.class' => GenericEvent::class, 'listener.name' => 'Sends'], $sent->attributes);
        self::assertSame(['event.listener', SpanStatus::Ok, '', null, true], [$sent->name, $sent->status, $sent->description, $sent->recorded, $sent->ended]);
        self::assertSame([SpanStatus::Error, 'mail server down', $failure, true], [$failed->status, $failed->description, $failed->recorded, $failed->ended]);

        $sends = ['event' => GenericEvent::class, 'listener' => 'Sends'];
        $fails = ['event' => GenericEvent::class, 'listener' => 'Fails'];
        self::assertSame([
            ['event.listener.invocations', 1.0, $sends],
            ['event.listener.invocations', 1.0, $fails],
            ['event.listener.errors', 1.0, $fails],
        ], $telemetry->counted);
        self::assertSame([['event.listener.duration', $sends], ['event.listener.duration', $fails]], $telemetry->measured);
    }

    #[Test]
    public function collaboratorsWithoutDeclaredTypesTakeTheAttributesAndLabelsSecond(): void
    {
        $collaborator = new class {
            /** @var list<mixed> */
            public array $calls = [];

            /** @return object */
            public function startSpan($name, $attributes)
            {
                $this->calls[] = [$name, $attributes['listener.name'] ?? null];

                return new class {
                    public function setStatus(\Stringable|string $status): void {}

                    public function end(): void {}
                };
            }

            public function increment($name, $labels): void
            {
                $this->calls[] = [$name, $labels['listener'] ?? null];
            }

            public function histogram($name, $value, $labels): void {}
        };

        (new ObservabilityBridge(tracer: $collaborator, metrics: $collaborator))->process(new GenericEvent(), 'L', static function (): void {});

        self::assertSame([['event.listener', 'L'], ['event.listener.invocations', 'L']], $collaborator->calls);
    }

    #[Test]
    public function worksWithTracerOnly(): void
    {
        $tracer = $this->tracer();

        (new ObservabilityBridge(tracer: $tracer))->process(new GenericEvent(), 'Listener', static function (): void {});

        self::assertCount(1, $tracer->spans);
    }

    #[Test]
    public function worksWithMetricsOnly(): void
    {
        $metrics = $this->metrics();

        (new ObservabilityBridge(metrics: $metrics))->process(new GenericEvent(), 'Listener', static function (): void {});

        self::assertCount(1, $metrics->histograms);
    }

    #[Test]
    public function minimalSpanWithOnlyEndIsSupported(): void
    {
        $span = new class {
            public bool $ended = false;

            public function end(): void
            {
                $this->ended = true;
            }
        };
        $tracer = new class ($span) {
            public function __construct(private readonly object $span) {}

            /** @param array<string, mixed> $attributes */
            public function startSpan(string $name, array $attributes = []): object
            {
                return $this->span;
            }
        };

        (new ObservabilityBridge(tracer: $tracer))->process(new GenericEvent(), 'L', static function (): void {});

        self::assertTrue($span->ended);
    }

    #[Group('fail-closed')]
    #[Test]
    public function incompatibleTracerFailsFast(): void
    {
        $this->expectException(MiddlewareException::class);
        $this->expectExceptionCode(EdCode::IncompatibleCollaborator->value);
        $this->expectExceptionMessage('requires a tracer providing');

        new ObservabilityBridge(tracer: new \stdClass());
    }

    #[Group('fail-closed')]
    #[Test]
    public function incompatibleMetricsCollectorFailsFast(): void
    {
        $this->expectException(MiddlewareException::class);
        $this->expectExceptionCode(EdCode::IncompatibleCollaborator->value);
        $this->expectExceptionMessage('requires a metrics collector providing');

        new ObservabilityBridge(metrics: new class {
            public function increment(string $name): void {}
        });
    }

    #[Group('fail-closed')]
    #[Test]
    public function spanWithoutEndIsReported(): void
    {
        $tracer = new class {
            /** @param array<string, mixed> $attributes */
            public function startSpan(string $name, array $attributes = []): object
            {
                return new \stdClass();
            }
        };

        $this->expectException(UnexpectedResultException::class);
        $this->expectExceptionCode(EdCode::UnexpectedResult->value);
        $this->expectExceptionMessage('expected a span exposing end()');

        (new ObservabilityBridge(tracer: $tracer))->process(new GenericEvent(), 'L', static function (): void {});
    }

    #[Test]
    public function recordedDurationIsPlausible(): void
    {
        $metrics = $this->metrics();

        (new ObservabilityBridge(metrics: $metrics))->process(new GenericEvent(), 'L', static function (): void {});

        self::assertGreaterThanOrEqual(0.0, $metrics->histograms[0][1]);
        self::assertLessThan(60_000.0, $metrics->histograms[0][1]);
    }
}
