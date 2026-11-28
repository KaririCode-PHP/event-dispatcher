# ADR-002: Per-Listener Middleware Architecture

## Status

Accepted — V4.0.0 · Revised V4.1.0

## Date

2026-03-01 · revised 2026-09-30

## Context

Cross-cutting concerns — logging, timing, retry, circuit breaking, rate
limiting, tracing — apply to individual listener invocations: a failing
listener should be retried or isolated on its own, not the whole dispatch.

### Prior Art

- **PSR-15** — onion-shaped `process($request, $handler)` middleware; the same
  composition shape is applied here per listener.
- **Symfony EventDispatcher** — no listener middleware; cross-cutting code
  lives inside listeners or in a decorated dispatcher.

## Decision

```php
interface ListenerMiddleware
{
    public function process(object $event, string $listener, \Closure $next): void;
}
```

`EventDispatcher::addMiddleware()` registers middleware; the first one added is
the outermost layer. The chain is built per invocation, and not at all when no
middleware is registered (fast path).

Rules every middleware must follow, derived from PSR-14:

1. pass the **same event instance** to `$next` ("Implementers MUST assume that
   the same object will be passed to all Listeners");
2. let the listener's throwable **propagate** unless it deliberately handles
   it (RetryMiddleware retries, then rethrows the original);
3. key per-listener state by `$listener`, which `ListenerNameResolver`
   guarantees to be distinct per listener (ADR-008).

The innermost link is a `void` closure, so listener return values never leak
("A Dispatcher MUST ignore return values from Listeners").

### What ships where (revised in 4.1.0)

| Concern          | Implementation                                        |
|------------------|-------------------------------------------------------|
| Timing           | `TimingMiddleware` — ring buffer, default capacity 1000 |
| Logging          | `LoggingMiddleware` — PSR-3                           |
| Retry            | `RetryMiddleware` — exponential backoff with jitter; injectable `sleep`/`random` |
| Circuit breaking | `CircuitBreakerBridge` → kariricode/circuit-breaker   |
| Rate limiting    | `RateLimiterBridge` → kariricode/rate-limiter         |
| Tracing, metrics | `ObservabilityBridge` → kariricode/observability      |
| Enrichment       | `ProcessorPipelineBridge` → kariricode/processor-pipeline |

### Revision 4.1.0

- **`CircuitBreakerMiddleware` removed.** It was a second, in-memory circuit
  breaker inside this package, duplicating kariricode/circuit-breaker
  (KaririCode Spec V4.3.3 §31: integration without duplication).
  `CircuitBreakerBridge` is the replacement.
- **`TimingMiddleware` bounded.** The measurement list grew without limit in
  long-running workers; it is now a ring buffer exposed through property hooks
  (`$measurements`, `$totalDurationMs`).
- **`RetryMiddleware` validated.** `maxAttempts: 0` used to skip the listener
  silently; invalid options now raise `MiddlewareException` (8130).
- **Distinct listener names** (ADR-008): all closures used to share the name
  "Closure", so their middleware state was merged.

## Consequences

### Positive

- Per-listener isolation: retry, circuit and rate-limit state follow the
  listener that failed.
- Composable stacks; removing all middleware yields plain PSR-14 dispatch.
- Each invocation is individually measurable.

### Negative

- One closure allocation per layer per invocation when middleware is present.
- No per-event-type filtering; a middleware that should skip some events must
  check `$event` itself.
- Middleware receives the listener's name, not the callable.
- Circuit breaking now requires kariricode/circuit-breaker or another
  implementation of the kariricode/contract `CircuitBreaker` (ADR-011).

## Alternatives Considered

1. **Per-dispatch middleware** — rejected: too coarse; one failing listener
   would retry or trip the whole dispatch.
2. **Decorating providers** — rejected: providers decide *which* listeners
   apply, not *how* they run.
3. **Attribute-bound middleware** (`#[Retry(3)]`) — deferred; would need
   ClassDiscoveryBridge to register per-listener stacks.

## References

- PSR-14 §Events, §Listeners, §Dispatcher — https://www.php-fig.org/psr/psr-14/
- PSR-15 — https://www.php-fig.org/psr/psr-15/
- ARFA 1.3 — P2 (Reactive Flow Composition), P5 (Continuous Observability)
