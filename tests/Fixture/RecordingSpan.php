<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Fixture;

/** A span with the signatures of kariricode/observability 4.0 to 7.1. */
final class RecordingSpan
{
    /** @var array<string, string|int|float|bool> */
    public array $attributes = [];
    public SpanStatus $status = SpanStatus::Unset;
    public string $description = '';
    public ?\Throwable $recorded = null;
    public bool $ended = false;

    public function __construct(public readonly string $name) {}

    public function setAttribute(string $key, string|int|float|bool $value): self
    {
        $this->attributes[$key] = $value;

        return $this;
    }

    public function recordException(\Throwable $exception): self
    {
        $this->recorded = $exception;

        return $this;
    }

    public function setStatus(SpanStatus $status, string $description = ''): self
    {
        $this->status = $status;
        $this->description = $description;

        return $this;
    }

    public function end(): void
    {
        $this->ended = true;
    }
}
