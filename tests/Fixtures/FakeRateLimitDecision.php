<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Fixtures;

use KaririCode\Contract\Resilience\RateLimitDecision;

/**
 * A kariricode/contract rate-limit decision with the values the test gives.
 */
final readonly class FakeRateLimitDecision implements RateLimitDecision
{
    public function __construct(
        public bool $allowed,
        public int $limit = 100,
        public int $remaining = 99,
        public int $retryAfter = 0,
        public int $resetAfter = 60,
    ) {}
}
