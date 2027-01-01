<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Fixture;

/** A tracer and metrics collector with the signatures of kariricode/observability 4.0 to 7.1. */
final class RecordingTelemetry
{
    /** @var list<RecordingSpan> */
    public array $spans = [];

    /** @var list<array{string, float, array<string, string>}> */
    public array $counted = [];

    /** @var list<array{string, array<string, string>}> */
    public array $measured = [];

    public function startSpan(string $name, SpanKind $kind = SpanKind::Internal, ?RecordingSpan $parent = null): RecordingSpan
    {
        return $this->spans[] = new RecordingSpan($name);
    }

    /** @param array<string, string> $labels */
    public function increment(string $name, float $value = 1.0, array $labels = []): void
    {
        $this->counted[] = [$name, $value, $labels];
    }

    /** @param array<string, string> $labels */
    public function histogram(string $name, float $value, array $labels = []): void
    {
        $this->measured[] = [$name, $labels];
    }
}
