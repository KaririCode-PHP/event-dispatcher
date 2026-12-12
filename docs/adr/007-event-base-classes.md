# ADR-007: Immutable Event and Opt-in StoppableEvent

## Status

Accepted — V4.1.0 (breaking)

## Date

2026-09-30

## Context

In 4.0.x the optional base class was `abstract class Event implements
StoppableEventInterface`, holding a mutable propagation flag. Every documented
example — the README quick start and the test fixtures — declared events as
`final readonly class X extends Event`. PHP rejects that at compile time:

```
Fatal error: Readonly class UserCreated cannot extend non-readonly class
KaririCode\EventDispatcher\Core\Event
```

(reproduced on PHP 8.4.23). Readonly and non-readonly classes cannot extend
each other, so one base class forced a choice between immutable events
(ARFA 1.3 P1) and stoppable events. Because the fixtures file failed to load,
the 4.0.x test suite had never passed.

### Prior Art

- **PSR-14** — events "MAY be mutable should the use case call for Listeners
  providing information back to the Emitter. However, if no such bidirectional
  communication is needed then it is RECOMMENDED that the Event be defined as
  immutable"; stopping is opt-in through `StoppableEventInterface`.
- **Symfony Contracts** — `Event` is a mutable base class carrying the stop
  flag; immutability is left to subclasses.

## Decision

Split the base class in two:

| Class            | Declaration                                        | Holds                                  | Subclass as                 |
|------------------|----------------------------------------------------|----------------------------------------|-----------------------------|
| `Event`          | `abstract readonly class`                          | `EventMetadata`                        | `final readonly class`      |
| `StoppableEvent` | `abstract class implements StoppableEventInterface` | `EventMetadata`, private flag, `stopPropagation()` | `final class` with `public readonly` data |

Plain objects stay valid events; both base classes are conveniences.

```php
use KaririCode\EventDispatcher\Core\Event;
use KaririCode\EventDispatcher\Core\StoppableEvent;

final readonly class UserRegistered extends Event
{
    public function __construct(public int $userId, public string $email)
    {
        parent::__construct();
    }
}

final class RouteRequested extends StoppableEvent
{
    public ?string $handler = null;          // answer written by a listener

    public function __construct(public readonly string $path)
    {
        parent::__construct();
    }
}
```

## Consequences

### Positive

- The documented usage compiles; events are immutable by default.
- Whether an event can be stopped is visible in its type.
- Matches the PSR-14 recommendation (immutable unless bidirectional).

### Negative

- Breaking: code that called `stopPropagation()` on an `Event` subclass must
  extend `StoppableEvent` instead.
- `StoppableEvent` subclasses cannot be `readonly` classes; they declare
  `public readonly` properties for their data.

## Alternatives Considered

1. **Keep the mutable `Event` and drop `readonly` from examples** — rejected:
   gives up ARFA P1 for the common case to serve the rarer one.
2. **A trait for stoppability** — rejected: a readonly class cannot hold the
   mutable flag regardless of where the code comes from.
3. **Track stopped events in the dispatcher (`WeakMap`)** — rejected: PSR-14
   asks the event itself through `isPropagationStopped()`.

## References

- PSR-14 §Events, §Stoppable Events — https://www.php-fig.org/psr/psr-14/
- PHP RFC: Readonly classes — https://wiki.php.net/rfc/readonly_classes
- ARFA 1.3 — P1 (Immutable State Transformation)
- KaririCode Spec V4.3.3 §5 — Type Taxonomy (Value Object vs. Entity)
