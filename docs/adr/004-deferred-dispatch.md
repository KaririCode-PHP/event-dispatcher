# ADR-004: Deferred Event Dispatch

## Status

Accepted — V4.0.0 · Revised V4.1.0 (breaking)

## Date

2026-03-01 · revised 2026-09-30

## Context

Domain events raised inside a database transaction can trigger side effects
(e-mails, webhooks, cache invalidation) before the transaction commits. If it
rolls back, the side effects have already happened. The common remedy is to
buffer the events and dispatch them only after a successful commit.

### Prior Art

- **League Event 3 `BufferedEventDispatcher`** — buffers events and releases
  them later; its subscription methods throw when the wrapped dispatcher cannot
  register listeners.
- **Transactional outbox** — persists events in the same transaction for a
  relay to publish; stronger guarantees, but requires storage (out of scope).

## Decision

`DeferredDispatcher` composes a PSR-14 dispatcher:

| Method                     | Behaviour                                            |
|----------------------------|------------------------------------------------------|
| `defer(object $event): void` | Buffers the event. No listener runs.               |
| `flush(): list<object>`    | Dispatches buffered events in FIFO order.            |
| `discard(): int`           | Drops the buffer; returns how many events it held.   |
| `pendingCount(): int`      | Number of buffered events.                           |

```php
use KaririCode\EventDispatcher\Deferred\DeferredDispatcher;

$deferred = new DeferredDispatcher($dispatcher);

$db->beginTransaction();
try {
    $deferred->defer(new OrderPlaced($orderId));
    $db->commit();
    $deferred->flush();            // side effects only after commit
} catch (\Throwable $e) {
    $db->rollBack();
    $deferred->discard();          // nothing leaks
    throw $e;
}
```

### Not a PSR-14 dispatcher (revised in 4.1.0, breaking)

PSR-14 says a dispatcher "MUST NOT return to the Emitter until all Listeners
have executed". 4.0.x implemented `EventDispatcherInterface` with a
`dispatch()` that returned immediately: an emitter relying on listeners to fill
a mutable event, or on a stoppable event, silently received an unprocessed
object. 4.1.0 drops the interface and renames `dispatch()` to `defer()`
returning `void`. Emitters that need listener results use the inner dispatcher.

### Flush semantics (revised in 4.1.0)

- `flush()` works on a snapshot: events deferred while flushing (for example by
  listeners) stay buffered for the next flush, so a flush always terminates.
- If the inner dispatcher throws, the events **after** the failing one go back
  to the head of the buffer and the throwable propagates. The failing event is
  **not** re-queued: some of its listeners may already have run
  (at-most-once for that event). 4.0.x cleared the buffer first and lost every
  event after the failure.

## Consequences

### Positive

- No side effects before commit; FIFO order preserved.
- A failing listener no longer drops unrelated events.
- The type system no longer advertises PSR-14 semantics that are not honoured.

### Negative

- Breaking: `dispatch()` → `defer()`, and the class can no longer be injected
  where an `EventDispatcherInterface` is expected.
- The caller owns the lifecycle; forgetting `flush()` drops events at the end
  of the request.
- In-memory only: a crash between commit and flush loses the buffer (use an
  outbox when that matters).

## Alternatives Considered

1. **Automatic flush via transaction hooks** — rejected: couples the package to
   an ORM/DBAL.
2. **Re-queue the failing event (at-least-once)** — rejected: listeners that
   already ran would run twice, and idempotency cannot be assumed.
3. **Keep implementing `EventDispatcherInterface`** — rejected: breaks the
   interface's contract (Liskov substitution).

## References

- PSR-14 §Dispatcher — https://www.php-fig.org/psr/psr-14/#dispatcher
- League Event 3 — https://event.thephpleague.com/3.0/
- ARFA 1.3 — P1 (events untouched while buffered), P2
