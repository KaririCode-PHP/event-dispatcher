<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Fixtures;

use KaririCode\Contract\Resilience\RateLimitDecision;
use KaririCode\Contract\Resilience\RateLimiter;

/**
 * A kariricode/contract rate limiter that answers every attempt the same
 * way and records the keys and costs it was asked for.
 */
final class FakeRateLimiter implements RateLimiter
{
    /** @var list<array{0: string, 1: int}> */
    public array $attempts = [];

    public function __construct(
        private readonly bool $allowed,
        private readonly int $retryAfter = 0,
    ) {}

    #[\Override]
    public function attempt(string $key, int $cost = 1): RateLimitDecision
    {
        $this->attempts[] = [$key, $cost];

        return new FakeRateLimitDecision($this->allowed, retryAfter: $this->retryAfter);
    }

    #[\Override]
    public function peek(string $key): RateLimitDecision
    {
        return new FakeRateLimitDecision($this->allowed, retryAfter: $this->retryAfter);
    }

    #[\Override]
    public function reset(string $key): void {}
}
