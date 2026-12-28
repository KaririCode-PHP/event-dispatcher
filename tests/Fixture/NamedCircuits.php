<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Fixture;

/**
 * Gives a circuit per name, and refuses the names that the registry of
 * kariricode/circuit-breaker refuses.
 */
final class NamedCircuits
{
    /** The rule of KaririCode\CircuitBreaker\ValueObject\CircuitName. */
    private const string NAME = '/^[A-Za-z0-9][A-Za-z0-9._-]{0,63}\z/';

    /** @var array<string, FakeCircuit> */
    public private(set) array $circuits = [];

    public function get(string $name): FakeCircuit
    {
        if (preg_match(self::NAME, $name) !== 1) {
            throw new \InvalidArgumentException("Circuit name is invalid: '{$name}'");
        }

        return $this->circuits[$name] ??= new FakeCircuit();
    }
}
