<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Integration;

/**
 * Remembers the bindings one ConfiguratorBridge registered, so the same
 * listener is refused the second time instead of running twice per event.
 *
 * Preconditions: a key names an event, a service and a method.
 *
 * Thread-safety: mutable; owned by a single bridge.
 *
 * Side effects: none outside itself.
 *
 * Example:
 *
 *     $ledger->add('App\\UserCreated App\\SendWelcomeEmail::__invoke');
 *
 * References: ADR-005; Spec V4.3.3 §28 (Fail Fast).
 *
 * @see https://www.php-fig.org/psr/psr-14/#listener-provider
 *
 * @internal
 */
final class BindingLedger
{
    /** @var array<string, true> */
    private array $keys = [];

    public function has(string $key): bool
    {
        return isset($this->keys[$key]);
    }

    public function add(string $key): void
    {
        $this->keys[$key] = true;
    }
}
