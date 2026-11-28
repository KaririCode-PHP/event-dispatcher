# ADR-011: Resilience and Processor Bridges on kariricode/contract

## Status

Accepted — V4.1.0 · Supersedes the circuit, limiter and pipeline rows of ADR-005

## Date

2026-11-28

## Context

ADR-005 typed every bridge by duck typing: kariricode/contract 4.0 did not
exist, and the contract the package could have required had no interfaces
for these roles. ADR-005 took the method sets from the sibling APIs it cites
as CircuitBreaker 4.0.3 and RateLimiter 4.0.3: `isAvailable()` and `call()`
on a circuit, `attempt()` returning `RateLimitResult{allowed, retryAfter}`,
and `process(object)` on a pipeline.

Since then the contract defines these roles, and the siblings implement it:

| Role | kariricode/contract | Implemented by |
|---|---|---|
| Circuit | `Resilience\CircuitBreaker`: `isOpen(): bool`, `execute(callable): mixed` (since 2.9) | kariricode/circuit-breaker 4.0 `CircuitBreaker`, through `ManualCircuitBreaker` |
| Limiter | `Resilience\RateLimiter`: `attempt(string, int): RateLimitDecision`, `peek()`, `reset()`; `RateLimitDecision` with `$allowed`, `$limit`, `$remaining`, `$retryAfter`, `$resetAfter` (since 2.10) | kariricode/rate-limiter 4.0 `RateLimiter` |
| Pipeline | `Processor\Processor`: `process(mixed): mixed` (2.x) | every processor of kariricode/processor-pipeline; its `Pipeline` (main, 4.0) has the same `process()` but does not declare the interface |

kariricode/circuit-breaker 4.0, the version being published, has no
`isAvailable()` or `call()`: its circuits implement the contract's
`CircuitBreaker`. The 4.1.0 review's `CircuitBreakerBridge` therefore
rejected every one of them with ED_8153. KaririCode
Specification V4.3.3 §31 puts inter-component contracts in
kariricode/contract, and the package requires it already, because
kariricode/exception builds on it (ADR-010). Typing the bridges costs no new
dependency.

### Prior Art

- kariricode/contract 2.9.0 copied `CircuitBreaker` from the patch shipped
  with kariricode/circuit-breaker 4.0.0, and 2.10.0 added `RateLimiter` and
  `RateLimitDecision` with the signatures kariricode/rate-limiter 4.0.0
  implements: the ports were written from the siblings, not for this package.
- The contract has no tracer or metrics interface yet; kariricode/observability
  still defines its own.

## Decision

- `CircuitBreakerBridge` takes a resolver `Closure(string): CircuitBreaker`
  (contract type). A resolver that returns anything else raises
  `MiddlewareException::incompatibleCollaborator()` (ED_8153) at the first
  dispatch, since the closure's return type cannot be checked earlier. An open
  circuit skips the listener, or raises `IntegrationException::circuitOpen()`
  (ED_8150) with `silentOnOpen: false`; a closed one runs the listener through
  `execute()`.
- `RateLimiterBridge` takes a `Resilience\RateLimiter` and reads `$allowed`
  and `$retryAfter` from the `RateLimitDecision`. The decision's shape is
  guaranteed by the type, so the 4.1.0 review's result check (ED_8154) is
  gone from this bridge. A denied attempt skips the listener, or raises
  `IntegrationException::rateLimitExceeded()` (ED_8151).
- `ProcessorPipelineBridge` takes a `Processor\Processor`. Its rule stays: the
  pipeline may change the event in place, and a different object back raises
  `UnexpectedResultException::eventSubstituted()` (ED_8152).
- `ObservabilityBridge` stays duck-typed until the contract defines tracing and
  metrics ports: it checks `startSpan()`, `increment()` and `histogram()` when
  constructed (ED_8153) and the returned span when used (ED_8154), as ADR-005
  describes.
- The siblings stay suggestions (`suggest`), not requirements: any
  implementation of the contract works.

## Consequences

### Positive

- kariricode/circuit-breaker 4.0 and kariricode/rate-limiter 4.0 plug in
  without adapters, and so does any other implementation of the ports.
- PHPStan and Psalm check the calls the bridges make; the runtime
  `method_exists()` checks of these three bridges are gone.
- One less failure mode: a limiter cannot return a malformed decision.

### Negative

- Breaking for 4.1.0-review users who passed duck-typed objects: they implement
  the contract interface instead, or wrap the object in a small adapter.
- The resolver's return type is still checked at dispatch time, not at
  construction.
- A kariricode/processor-pipeline `Pipeline` needs a three-line adapter
  (README §6.11) until that package declares the port on `Pipeline`, the
  composite of its processors.
- ObservabilityBridge keeps the runtime checks and the static-analysis blind spot
  of ADR-005 until the contract grows tracing ports.

## Alternatives Considered

1. **Keep duck typing, update the method names** — rejected: it would track
   each sibling's API by hand again, and the contract exists so that it need not.
2. **Accept both shapes** — rejected: two code paths per bridge for no current
   consumer of the old shape; 4.1.0 is the first installable release.
3. **Require the sibling packages** — rejected for the reason in ADR-005: their
   stores and exporters would land in every installation.

## References

- KaririCode Specification V4.3.3 §31 (inter-component contracts), §8.4 (exception families)
- kariricode/contract changelog, 2.9.0 and 2.10.0 (resilience ports) — https://github.com/KaririCode-PHP/contract/blob/main/CHANGELOG.md
- M. Fowler, CircuitBreaker — https://martinfowler.com/bliki/CircuitBreaker.html
- RFC 6585 §4 (429 Too Many Requests, Retry-After) — https://www.rfc-editor.org/rfc/rfc6585#section-4
- ARFA 1.3 — P4 (protocol agnosticism)
