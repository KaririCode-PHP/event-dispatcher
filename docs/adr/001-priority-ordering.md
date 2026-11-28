# ADR-001: Listener Priority Ordering

## Status

Accepted — V4.0.0 · Revised V4.1.0

## Date

2026-03-01 · revised 2026-09-30

## Context

PSR-14 leaves ordering to the listener provider — it "may determine both what
Listeners are relevant and the order in which to return them by whatever means
it chooses" — and obliges the dispatcher to call listeners "in the order they
are returned from a ListenerProvider". The package ships three registering
providers (`ListenerProvider`, `ContainerProvider`, `WildcardProvider`), a
composite (`AggregateProvider`) and a caching decorator (`CachedProvider`).
All of them need one deterministic, predictable rule.

### Prior Art

- **Symfony EventDispatcher** — integer priority; "the higher this value, the
  earlier an event listener will be triggered in the chain (defaults to 0)".
- **League Event 3** — `PrioritizedListenerRegistry` with an integer priority
  and `ListenerPriority` constants, default `NORMAL`.

Erratum: the 4.0.0 text of this ADR claimed that Symfony uses the opposite
convention and that League Event is FIFO-only. Both claims were wrong; the
convention chosen here is the same as Symfony's and League's.

## Decision

**Descending integer priority** (higher value runs earlier) with a **FIFO
tiebreak** among equal priorities.

| `ListenerPriority` case | Weight | Intended use                              |
|-------------------------|-------:|-------------------------------------------|
| `Critical`              |    256 | Security gates, authorisation             |
| `High`                  |    128 | Validation, infrastructure                |
| `Normal`                |      0 | Application logic (default)               |
| `Monitor`               |   -256 | Logging, metrics, auditing                |

Any integer is accepted; the pure enum only names well-known anchors
(`ListenerPriority::High->weight()`).

### Implementation

Registering providers store `[listener, priority, sequence]` and sort with

```php
usort($candidates, static fn (array $a, array $b): int
    => [$b[1], $a[2]] <=> [$a[1], $b[2]]);   // priority desc, sequence asc
```

### Type hierarchy (revised in 4.1.0)

Candidates are collected for the event's class, its parents and its interfaces
(`EventTypeResolver`) *before* sorting. A priority-100 listener registered for
an interface therefore runs before a priority-0 listener registered for the
concrete class. In 4.0.x `ContainerProvider` matched the exact class only,
which also violated the PSR-14 parent-type rule (see ADR-003 for wildcards).

## Consequences

### Positive

- Same convention as Symfony and League Event — no surprise for developers
  coming from either.
- Deterministic: equal priorities always keep registration order.
- One ordering rule shared by `ListenerProvider`, `ContainerProvider` and
  `WildcardProvider`.

### Negative

- Priorities are only comparable inside one provider. `AggregateProvider`
  yields provider by provider because PSR-14 providers return bare callables
  without priorities; put the provider whose listeners must run first at the
  front.

## Alternatives Considered

1. **Ascending weight** — rejected: contradicts the two most used PHP
   dispatchers and reads backwards ("priority 100 runs after 0").
2. **before/after constraints** — rejected: needs listener identity at
   registration time and cycle detection.
3. **FIFO only** — rejected: security gates must run before application code
   regardless of registration order.

## References

- PSR-14 §Listener Provider, §Dispatcher — https://www.php-fig.org/psr/psr-14/
- Symfony `EventDispatcherInterface::addListener()` —
  https://github.com/symfony/event-dispatcher/blob/v4.3.2/EventDispatcherInterface.php
- League Event 3 — https://event.thephpleague.com/3.0/
- ARFA 1.3 — P2 (Reactive Flow Composition)
