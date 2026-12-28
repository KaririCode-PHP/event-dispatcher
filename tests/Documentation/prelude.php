<?php

declare(strict_types=1);

/*
 * Shared fixture of the README's PHP examples. kcode docs:examples:run runs
 * every example in a fresh process after this file, so the examples that go
 * on from the quickstart find what it built.
 */

use KaririCode\EventDispatcher\Core\EventDispatcher;
use KaririCode\EventDispatcher\Core\ListenerProvider;
use KaririCode\EventDispatcher\Tests\Fixture\NamedCircuits;

$provider = new ListenerProvider();
$dispatcher = new EventDispatcher($provider);

// kariricode/circuit-breaker is optional and not installed here: its registry is
// stood in for by one with the same rule for names.
if (!class_exists('KaririCode\CircuitBreaker\Core\CircuitBreakerRegistry')) {
    class_alias(NamedCircuits::class, 'KaririCode\CircuitBreaker\Core\CircuitBreakerRegistry');
}
$registry = new NamedCircuits();
