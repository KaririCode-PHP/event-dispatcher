# Changelog

All notable changes to this package will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [4.1.0] - 2026-09-30

First release in which the package installs from Packagist and its test suite
runs green (on PHP 8.4.23). 4.0.x required a non-existent package and its
fixtures could not be autoloaded, so none of the 4.0.x behaviour below had
ever been executed. Strict SemVer would call for 5.0.0 because of the breaking
changes; 4.1.0 is used because no 4.0.x release was installable.

### Breaking

- `Core\Event` is now `abstract readonly` and no longer stoppable. Events that
  call `stopPropagation()` must extend the new `Core\StoppableEvent` (ADR-007).
- `DeferredDispatcher` no longer implements `Psr\EventDispatcher\EventDispatcherInterface`;
  `dispatch()` was renamed to `defer(object $event): void` (ADR-004).
- `AsyncDispatcher` no longer implements `EventDispatcherInterface` and is now
  `final readonly` (ADR-006).
- `EventDispatcher::getProvider()` replaced by the `public readonly $provider` property.
- `EventDispatcher::subscribe()` returns the number of registered bindings.
- `TimingMiddleware::getMeasurements()` / `totalDurationMs()` replaced by the
  `$measurements` (`list<ListenerTiming>`) and `$totalDurationMs` property hooks.
- Removed: `Middleware\CircuitBreakerMiddleware` (use `Integration\CircuitBreakerBridge`),
  `Enum\DispatchMode`, `Contract\EventStore`, `Core\ResolvesListenerName` (now
  `Core\ListenerNameResolver`), and the never-thrown factories
  `dispatchFailed`, `allListenersFailed`, `missingTypeHint`, `invocationFailed`,
  `duplicateListener` (codes 8100, 8101, 8111–8113, 8120 retired).
- Malformed subscriber bindings, configuration entries and unknown classes now
  throw instead of being skipped.
- Wildcard patterns must contain exactly one `*`, at the end.

### Fixed

- `composer.json` required `kariricode/contract ^4.0`, which does not exist on
  Packagist and was not used; the package could not be installed.
- `final readonly class X extends Event` — the README quick start — was a fatal
  error (readonly class extending a non-readonly class).
- `EventDispatcher` accepted only its own provider contract, so `CachedProvider`,
  `AggregateProvider`, `WildcardProvider` and `ContainerProvider` raised a
  TypeError. It now composes any PSR-14 provider.
- `AsyncDispatcher::dispatch()` discarded throwables raised after a
  `Fiber::suspend()`; the first throwable now always propagates and no further
  listener starts.
- `DeferredDispatcher::flush()` lost every event queued after a failing one; the
  remainder is now re-queued.
- `ContainerProvider` matched the exact class only; parent classes and
  interfaces now match, as PSR-14 requires. `WildcardProvider` also tests
  parents and interfaces.
- All closures shared the listener name `"Closure"`, so circuit breakers, rate
  limits and metrics merged them; names now follow the definition site (ADR-008).
- `ObservabilityBridge` called `$tracer->endSpan()`, which the ecosystem tracer
  does not have; spans now end with `$span->end()` and carry an ok/error status.
- `ProcessorPipelineBridge` passed a substituted event object to listeners
  (PSR-14 violation, stop flag lost); substitution now throws, and
  pre-processing runs once per event instead of once per listener.
- `RateLimiterBridge` keys collided (`A\B::c` vs `A_B::c`).
- `ClassDiscoveryBridge` silently skipped unknown classes and created one
  instance per attribute.
- `RetryMiddleware` with `maxAttempts: 0` skipped the listener silently.
- `TimingMiddleware` grew without bound in long-running workers.
- `AggregateProvider` yielded duplicate keys (`yield from`), which made
  `iterator_to_array()` with preserved keys drop listeners.
- Bridges threw generic `\RuntimeException`; they now throw
  `IntegrationException` with codes 8150–8154.

### Added

- `Core\StoppableEvent`, `Core\EventTypeResolver`, `Core\ListenerNameResolver`,
  `Core\SubscriberBinder`, `Core\LazyListener`, `Core\InstanceResolver`.
- `Contract\NamedListener` (property hook `$listenerName`).
- `Exception\MiddlewareException` (8130) and `Exception\IntegrationException` (8150–8154).
- `ValueObject\ListenerTiming`; `TimingMiddleware(capacity:)`.
- `RetryMiddleware(sleep:, random:)`: injectable wait and jitter source, for
  non-blocking waits under Swoole/event loops and deterministic tests.
- `ClassDiscoveryBridge` registers classes implementing `EventSubscriber` (the
  subscriber auto-discovery of 3.x, without a marker attribute), shares one
  instance with their attribute bindings, ignores interfaces and traits and
  skips abstract subscribers.
- `phpstan.neon` (level max + strict rules), `.php-cs-fixer.dist.php`,
  `infection.json5` (mutation testing, min covered MSI 95), `.gitignore`, `LICENSE`.
- ADR-007 (event base classes), ADR-008 (listener identity); ADR-001–006 and
  SPEC-001 revised, including an erratum: Symfony and League Event order
  priorities the same way as this package.
- Ecosystem error-code tables name the package AsyncPrimitives (formerly
  AsyncHelper, renamed before its first publication).
- Tests: 139 → 284 (fixtures split one class per file, regression tests for
  every fix, PSR-14 parent-type conformance for every provider); line coverage
  100% (pcov); mutation testing covered MSI 97% (Infection).

### Upgrading from 4.0.x

| 4.0.x | 4.1.0 |
|---|---|
| `class X extends Event` + `stopPropagation()` | `final class X extends StoppableEvent` |
| `$deferred->dispatch($event)` | `$deferred->defer($event)` |
| `$dispatcher->getProvider()` | `$dispatcher->provider` |
| `$timing->getMeasurements()` | `$timing->measurements` (`ListenerTiming` objects) |
| `new CircuitBreakerMiddleware(...)` | `new CircuitBreakerBridge(fn (string $l) => $registry->circuit($l))` |
| `$dispatcher->listen()` on a composed/cached provider | register on the concrete `ListenerProvider` |

## [4.0.3] - 2026-03-08

### Changed

- **`dispatchUntil` docs** — corrected the description: the loop stops on a condition evaluated over the event's state, not on listener return values (dispatch is void, so returns are unobservable).

## [4.0.0] - 2026-03-01

Complete rewrite targeting PHP 8.4+, ARFA 1.3, PSR-14 strict compliance.

### Added

- **Core:** `EventDispatcher` with per-listener middleware chain, `dispatchWithResult()`, `dispatchUntil()`, and subscriber support
- **Core:** `ListenerProvider` with descending priority ordering and FIFO tiebreak (ADR-001)
- **Core:** `Event` abstract base class with `EventMetadata` and `StoppableEventInterface`
- **Core:** `ResolvesListenerName` shared trait for human-readable listener identification
- **Async:** `AsyncDispatcher` — Fiber-based concurrent dispatch with fault isolation (ADR-006)
- **Deferred:** `DeferredDispatcher` — buffer/flush/discard pattern for transactional safety (ADR-004)
- **Providers:** `AggregateProvider`, `CachedProvider` (warmUp/freeze), `ContainerProvider` (PSR-11 lazy), `WildcardProvider` (prefix matching, ADR-003)
- **Middleware:** `TimingMiddleware`, `LoggingMiddleware` (PSR-3), `RetryMiddleware` (exponential+jitter), `CircuitBreakerMiddleware` (in-memory FSM) — all per-listener (ADR-002)
- **Integration:** `CircuitBreakerBridge` → `kariricode/circuit-breaker` (ADR-005)
- **Integration:** `RateLimiterBridge` → `kariricode/rate-limiter` (ADR-005)
- **Integration:** `ObservabilityBridge` → `kariricode/observability` (ADR-005)
- **Integration:** `ProcessorPipelineBridge` → `kariricode/processor-pipeline` (ARFA 1.3 P2)
- **Integration:** `ClassDiscoveryBridge` — attribute-based auto-discovery (`#[EventListener]`, `#[OnEvent]`)
- **Integration:** `ConfiguratorBridge` — declarative config-driven listener registration
- **Contracts:** `ListenerProvider`, `ListenerMiddleware`, `EventSubscriber`, `EventStore`
- **Attributes:** `#[EventListener]` (class-level), `#[OnEvent]` (method-level) — PHP 8.4 repeatable
- **Enums:** `DispatchMode` (Sync/Async/Deferred/Queued), `ListenerPriority` (Monitor/Normal/High/Critical)
- **ValueObjects:** `EventMetadata`, `DispatchResult`, `ListenerResult` — all `readonly`
- **Exceptions:** Structured hierarchy with error code ranges (8100-8159)
- **Docs:** 6 ADRs, full SPEC-001, CHANGELOG, CONTRIBUTING
- **Tests:** 25 files — Unit (15), Integration (7), Conformance (1), Fixtures (1)

### Architecture

- ARFA 1.3 full compliance (P1-P5)
- PSR-14 strict compliance (verified by Conformance test suite)
- Zero external dependencies (PSR packages only)
- Dual middleware/bridge strategy (ADR-005)
- 34 source files, 2601 LOC, 114% test ratio

### Breaking Changes (from V3.x)

- Namespace changed from `KaririCode\EventDispatcher` V3 to V4 contract interfaces
- `EventDispatcher` constructor now requires `ListenerProvider` contract (was PSR-14 `ListenerProviderInterface`)
- Priority ordering reversed: higher value = earlier execution (was lower = earlier)
- Middleware interface changed from `EventMiddleware` to `ListenerMiddleware` (per-listener, not per-dispatch)
- `Event` base class now carries `EventMetadata` (correlation/causation IDs)
