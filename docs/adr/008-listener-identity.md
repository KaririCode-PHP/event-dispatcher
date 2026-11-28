# ADR-008: Stable Listener Identity

## Status

Accepted — V4.1.0

## Date

2026-09-30

## Context

Per-listener middleware keys its state by the listener's name: circuits,
rate-limit buckets, metric labels, span attributes. In 4.0.x the name resolver
returned the literal `"Closure"` for every closure, and `ConfiguratorBridge`
wrapped container services in closures. All closures and all configured
services therefore shared one circuit, one rate-limit bucket and one metric
series: a single failing closure could open the circuit for every other closure
listener in the application.

### Prior Art

- **PHP 8.4 closure names** — anonymous closures are named after their
  definition site: `{closure:Scope::method():line}` inside a method,
  `{closure:/path/file.php:line}` at file scope (observed on PHP 8.4.23).
- **First-class callables** — `$obj->handle(...)` reflects as the method
  `handle` with its scope class.

## Decision

`ListenerNameResolver` (final, stateless) derives the identity:

| Listener                     | Identity                               |
|------------------------------|----------------------------------------|
| `NamedListener`              | its `$listenerName` property           |
| `[$object, 'method']`        | `Class::method`                        |
| `'Class::method'`, `'fn'`    | the string itself                      |
| invokable object             | `Class::__invoke`                      |
| first-class callable         | `Class::method` or the function name   |
| anonymous closure            | PHP 8.4 name (definition site)         |

`Contract\NamedListener` (`public string $listenerName { get; }`) lets wrappers
declare the identity of what they wrap. `LazyListener` implements it as
`serviceId::method`. `RateLimiterBridge` URL-encodes identities before using
them as storage keys.

## Consequences

### Positive

- Distinct state per listener; readable identities in logs, metrics and traces.
- Wrappers keep the wrapped service's identity.

### Negative

- Identities of closures contain class/method names or file paths and appear in
  metric labels.
- Moving a closure or renaming a class changes its identity, which resets its
  circuit and bucket.
- Closures created on the same line (in a loop or factory) share an identity;
  use an invokable class or `NamedListener` when that matters.

## Alternatives Considered

1. **`spl_object_id()`** — rejected: differs per process and request, useless
   for shared (Redis-backed) circuits and buckets and for metrics.
2. **Hash of the closure's code** — rejected: needs source access, unstable
   across deploys.
3. **Mandatory names at registration** — rejected: PSR-14 accepts any callable.

## References

- PHP RFC: Property Hooks — https://wiki.php.net/rfc/property-hooks
- PHP manual, ReflectionFunction — https://www.php.net/manual/en/class.reflectionfunction.php
- ARFA 1.3 — P5 (Continuous Observability)
