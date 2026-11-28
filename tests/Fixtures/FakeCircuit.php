<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Fixtures;

use KaririCode\Contract\Resilience\CircuitBreaker;

/**
 * A kariricode/contract circuit breaker whose state the test sets, counting
 * the operations it runs.
 */
final class FakeCircuit implements CircuitBreaker
{
    public int $callCount = 0;

    public bool $lastCallSucceeded = false;

    public function __construct(
        private readonly bool $open = false,
    ) {}

    #[\Override]
    public function execute(callable $operation): mixed
    {
        ++$this->callCount;

        try {
            $result = $operation();
            $this->lastCallSucceeded = true;

            return $result;
        } catch (\Throwable $e) {
            $this->lastCallSucceeded = false;

            throw $e;
        }
    }

    #[\Override]
    public function isOpen(): bool
    {
        return $this->open;
    }
}
