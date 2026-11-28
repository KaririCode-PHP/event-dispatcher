# ADR-006: Cooperative Fiber Dispatch

## Status

Accepted — V4.0.0 · Revised V4.1.0 (breaking)

## Date

2026-03-01 · revised 2026-09-30

## Context

Some listeners are written as cooperative steps: they call `Fiber::suspend()`
between units of work so that other listeners can progress. Running them one
after another inside plain calls fails, because `Fiber::suspend()` outside a
fiber is an error.

### Prior Art

- **PHP Fibers RFC** — fibers are a primitive, not a scheduler; something must
  decide when a suspended fiber resumes.
- **Revolt / AMPHP v3** — event loops that own their fibers and resume them when
  I/O is ready.
- **KaririCode EventLoop / Async** — the ecosystem's loop and promise layer.

## Decision

`AsyncDispatcher` starts each listener in its own fiber, in provider order, and
resumes suspended fibers round-robin until all finish. It is a **cooperative
scheduler for listeners that suspend themselves**, not an event loop.

### Revision 4.1.0

1. **Error handling.** 4.0.x collected throwables raised after a suspension into
   a local array and discarded it — silent failures — while throwables raised
   before the first suspension escaped and left other fibers suspended. Now the
   first throwable always propagates unchanged, no further listener is started,
   and fibers still suspended are never resumed: PHP unwinds them (running
   their `finally` blocks) when they go out of scope. Verified on PHP 8.4.23 and
   covered by regression tests.
2. **No PSR-14 interface.** PSR-14 requires listeners to be called
   "synchronously in the order they are returned from a ListenerProvider".
   Interleaving is not that, and a stoppable event stopped after a suspension
   cannot prevent listeners that already started. The class no longer
   implements `EventDispatcherInterface` (breaking for code that type-hinted
   it that way).

### When to use

| Scenario                                              | Use                                   |
|-------------------------------------------------------|---------------------------------------|
| Standard dispatch, middleware                         | `EventDispatcher`                     |
| Side effects after commit                             | `DeferredDispatcher` → `EventDispatcher` |
| Listeners written as cooperative steps                | `AsyncDispatcher`                     |
| Non-blocking I/O (HTTP, database, sockets)            | kariricode/async or an event loop — not this class |

## Consequences

### Positive

- No dependency; deterministic, PSR-14-style error propagation; no silent
  failures.
- Listeners that never suspend behave exactly as with `EventDispatcher`.

### Negative

- No parallelism and no I/O benefit unless listeners suspend themselves.
- Fibers owned by another scheduler must not run here: this class would resume
  them out of band.
- No middleware support.
- A listener that suspends forever keeps `dispatch()` from returning.

## Alternatives Considered

1. **Bridge to kariricode/eventloop** — deferred: it would make the loop a
   dependency; candidate for a future bridge.
2. **Remove the class** — considered; kept because cooperative listeners are a
   valid dependency-free use case, now with honest semantics.
3. **Aggregate all errors into one exception** — rejected: PSR-14 error handling
   requires the original throwable to reach the emitter.

## References

- PSR-14 §Dispatcher, §Error handling — https://www.php-fig.org/psr/psr-14/
- PHP RFC: Fibers — https://wiki.php.net/rfc/fibers
- PHP manual, Fibers — https://www.php.net/manual/en/language.fibers.php
- ARFA 1.3 — P2 (Reactive Flow Composition)
