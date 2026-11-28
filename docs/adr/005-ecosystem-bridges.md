# ADR-005: Ecosystem Integration Bridges

## Status

Accepted — V4.0.0 · Revised V4.1.0 · Partly superseded by ADR-011

## Date

2026-03-01 · revised 2026-09-30

## Context

Sibling packages provide circuit breaking, rate limiting, observability,
processing pipelines, class discovery and configuration. The dispatcher should
use them without depending on them.

### Prior Art

- 4.0.x declared `kariricode/contract: ^4.0` in `require` to share interfaces.
  That version does not exist on Packagist (the latest is 2.8.6) and no class
  from it was imported, so the requirement only made the package
  uninstallable. It was removed in 4.1.0.
- The KaririCode Specification (V4.3.3 §31) puts inter-component contracts
  in kariricode/contract; while the contract had none for these roles, duck
  typing was the only dependency-free option. ADR-011 types the bridges whose
  roles the contract now defines.

## Decision

Bridges in `Integration/` accept an `object` (or a resolver closure) and call a
documented method set. Since 4.1.0 every bridge:

1. validates its collaborator on construction (`method_exists`) and throws
   `IntegrationException::incompatibleCollaborator()` (8153) otherwise;
2. validates values it receives back (result shape, span object) and throws
   `unexpectedResult()` (8154) otherwise;
3. raises domain exceptions instead of `\RuntimeException`: 8150 circuit open,
   8151 rate limit exceeded, 8152 event substituted.

### Duck-typed contracts

Since ADR-011 only the `ObservabilityBridge` rows apply: the circuit, limiter
and pipeline bridges take the kariricode/contract types of their roles, and
the 8153/8154 checks remain for the observability collaborators. Since
ADR-010 those codes come from `MiddlewareException::incompatibleCollaborator()`
and `UnexpectedResultException::unexpectedResult()`.

| Bridge                    | Collaborator | Required                                       | Used when present                  |
|---------------------------|--------------|------------------------------------------------|------------------------------------|
| `CircuitBreakerBridge`    | circuit      | `isAvailable(): bool`, `call(callable): mixed` | —                                  |
| `RateLimiterBridge`       | limiter      | `attempt(string, int)` → object with `bool $allowed` | `int $retryAfter`            |
| `ObservabilityBridge`     | tracer       | `startSpan(string, array)` → span with `end()` | `setStatus(string, string)`, `recordException(\Throwable)` |
| `ObservabilityBridge`     | metrics      | `increment(string, array)`, `histogram(string, float, array)` | —                   |
| `ProcessorPipelineBridge` | pipeline     | `process(object): mixed`                       | —                                  |

Sources of these shapes: CircuitBreaker v4.0.3 (`CircuitRegistry::circuit()`
returns a `CircuitBreaker` with `isAvailable()`/`call()`), RateLimiter v4.0.3
(`RateLimiter::attempt()` returns `RateLimitResult{allowed, retryAfter}`),
Contract V3.x Observability (`Tracer::startSpan()`, `Span::end()`,
`Span::setStatus('ok'|'error', ...)`) and Observability V3.1
(`Span::recordException()`). Newer versions of those packages must be checked
against this table.

`ClassDiscoveryBridge` and `ConfiguratorBridge` take class names or
configuration arrays and only need PSR-11 (optional).

### Revision 4.1.0

- **ObservabilityBridge** called `$tracer->endSpan($span)`, which the ecosystem
  tracing contract does not define, so every traced listener failed. Spans now
  end with `$span->end()`, get status `ok`/`error` and `recordException()`
  when available. The span name is the constant `event.listener`, with the
  listener in attributes (OpenTelemetry asks for low-cardinality span names).
- **ProcessorPipelineBridge** handed the listener the pipeline's *returned*
  object. PSR-14 requires the same instance for every listener, and a
  `stopPropagation()` on the copy was invisible to the dispatcher. Returning a
  different object now throws 8152; pre-processing runs once per event instance
  (`WeakMap`) instead of once per listener.
- **RateLimiterBridge** sanitised keys with collisions (`A\B::c` and `A_B::c`
  shared a bucket); keys are now `rawurlencode()`d.
- **ClassDiscoveryBridge** also registers classes implementing `EventSubscriber`
  (the subscriber auto-discovery of 3.x) and ignores interfaces and traits
  returned by scanners.
- **ClassDiscoveryBridge / ConfiguratorBridge** fail fast on unknown classes,
  malformed configuration and non-subscribers (they used to skip or emit PHP
  warnings), share one instance per discovered class, and wrap container
  services in `LazyListener`, which keeps the service's identity.
- **CircuitBreakerMiddleware** removed: a duplicate of kariricode/circuit-breaker.

## Consequences

### Positive

- `composer require` works; no sibling package is mandatory.
- Misconfiguration fails at boot with a stable error code instead of
  "Call to undefined method" at the first event.
- One circuit breaker, one rate limiter: the ecosystem's.

### Negative

- Static analysis can only confirm `method_exists`; argument and return types of
  duck-typed calls are checked at runtime.
- Bridges must be re-validated whenever a sibling package changes its API.

## Alternatives Considered

1. **Hard-require the sibling packages** — rejected: pulls their dependencies
   (Redis clients, exporters) into every installation.
2. **Require kariricode/contract** — blocked until Contract V4.0 exists on
   Packagist; revisit then, it would replace duck typing with interfaces.
3. **Interfaces owned by this package** — rejected: siblings would have to
   implement the dispatcher's interfaces, inverting the dependency.

## References

- PSR-14 §Events, §Error handling — https://www.php-fig.org/psr/psr-14/
- OpenTelemetry Trace API, Span — https://opentelemetry.io/docs/specs/otel/trace/api/#span
- M. Fowler, CircuitBreaker — https://martinfowler.com/bliki/CircuitBreaker.html
- RFC 6585 §4 (429 Too Many Requests, Retry-After) — https://www.rfc-editor.org/rfc/rfc6585#section-4
- ARFA 1.3 — P3 (Adaptive Context Awareness), P4, P5
