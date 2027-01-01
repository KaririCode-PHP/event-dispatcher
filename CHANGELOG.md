# Changelog

All notable changes to this package will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- `ObservabilityBridge` accepts the tracer and the metrics of
  `kariricode/observability` 4.0 or later as they are. Before, the constructor took
  them and the first listener call failed with a `TypeError`, so each application
  wrote an adapter. An adapter with the documented signatures still works.

## [5.3.0] - 2026-12-28

### Changed

- **`kariricode/exception` ^3.0 is required.** 2.x is no longer accepted, because its support ends.
  Exception 3.0 changes no class, family, code or message of the exceptions of this package. Only code that
  uses `InvalidCodeBlockException`, `InvalidErrorCodeTableException` or `InvalidFailureException` of
  `kariricode/exception` may have to change: 3.0 replaces the last two by six classes, and every one is
  built by a named constructor. See its
  [upgrade guide](https://github.com/KaririCode-PHP/exception/blob/main/UPGRADE.md#upgrading-from-2x-to-30).
  An application that still needs 2.x stays on 5.2.1, the last release that accepts it; with a range such as
  `^5.0`, Composer chooses that release.

## [5.2.1] - 2026-12-28

### Fixed

- The package installs with `kariricode/exception` 3.x as well as 2.x. The
  exception classes and codes are the same with either.
- A subscriber whose `getSubscribedEvents()` returns a list instead of a map of
  event names fails with `InvalidListenerException` (`ED_8117`), as any other
  malformed binding does, and no longer with a `TypeError`.

### Changed

- For contributors: DevKit 1.15.0 with its own cognitive complexity check, and
  an instruction baseline measured again on unchanged code.
- For contributors: the tests that check a refusal form the group `fail-closed`, which
  `composer security` runs.
- The package declares KaririCode Specification 4.11.0 (`extra.kariricode.spec`), and its quality
  record is [QD-V4110-COMPLIANCE](docs/quality/QD-V4110-COMPLIANCE.md). CI runs the gates with
  KaririCode DevKit 1.15.0, pinned by version and SHA-256.

### Documentation

- The README opens with what the library is for, its use cases and its feature
  families (Specification 4.11.0 §17.2, E-101).
- Every public type is tagged `@api` and its docblock has an example that runs;
  the stoppable-event example of the README runs by itself.
- The circuit breaker example of the README uses names that the registry of
  `kariricode/circuit-breaker` accepts; the old one failed on every call.
- SECURITY.md says that a class or a method that is not there fails on the first
  dispatch, and not at boot, for a `ConfiguratorBridge` listener that a container
  builds.
- SECURITY.md and SPEC-001 §9 say, as the README does, that
  `ObservabilityBridge` needs an adapter for `kariricode/observability`.

## [5.2.0] - 2026-12-22

### Added

- `ConfiguratorBridge` takes `refuseRepeats: true` and then refuses a binding
  (event, service and method) listed twice in one call or registered by an
  earlier one, with `ProviderException::bindingRepeated()` (`ED_8124`), before
  anything is registered. 6.0.0 will always refuse it, so pass it now. Without
  it, a repeat registers its listener again, as in 5.1 (Specification §32.3).
- `SubscriberBinder::bindings()` lists the checked bindings of a subscriber
  without registering them.

### Changed

- `ConfiguratorBridge::registerFromConfig()` registers all or nothing. Every
  entry is checked and built before the first registration, and if the
  provider fails midway the listeners it took are removed; what an earlier
  call registered stays. Before, a malformed fifth entry left the first four
  registered.
- `SubscriberBinder::bind()` registers all of a subscriber's bindings or none.

## [5.1.1] - 2026-12-19

### Changed

- SECURITY.md says how to report a vulnerability and which versions are
  supported. The code is that of 5.1.0.

## [5.1.0] - 2026-12-17

Conformance with KaririCode Specification 4.8.1 (ADR-012). Nothing a 5.0
caller uses is removed; codes and messages stay as they were.

### Added

- One named constructor per rule (§8.4, E-073):
  `ProviderException::listenersNotAnArray()`, `subscribersNotAList()`,
  `bindingsNotAList()`, `bindingMalformed()` and
  `subscriberNotAClassName()`; `MiddlewareException::argumentBelowMinimum()`,
  which takes the minimum as a number, `tracerWithoutStartSpan()`,
  `metricsWithoutIncrementAndHistogram()` and `notACircuitBreaker()`;
  `UnexpectedResultException::spanWithoutEnd()`.
- Typed failure data, `public private(set)`:
  `InvalidListenerException::$listenerType`, `$className`, `$method`,
  `$eventName`; `ListenerResolutionException::$serviceId`;
  `ProviderException::$providerClass`, `$path`;
  `MiddlewareException::$middleware`, `$argument`, `$minimum`, `$role`;
  `IntegrationException::$listener`, `$retryAfter`;
  `UnexpectedResultException::$eventClass`, `$returnedType`, `$bridge`.
- Instruction lane `event-dispatcher-dispatch`, with OPcache and with JIT,
  its baseline in `tools/quality/devkit-instructions.json` and
  `composer perf-cachegrind` (§13.4); 5.1.0 counts the same instructions as
  5.0.0.
- `ExceptionShapeTest` and `TestNamesTest` in the conformance suite; the
  exception test checks each rule's message and data, and the behaviour
  tests check which rule fired, not only its code.

### Changed

- The bridges, the middleware and `ConfiguratorBridge` raise the new named
  constructors.
- `DeferredDispatcher::flush()` puts the events that wait for the next
  flush back after its loop, not inside it (KC-PERF-007, which Devkit 1.9.0
  reports); the order is the same.
- The eight inline `@var mixed` tags that stay and the `@psalm-suppress` of
  `ListenerNameResolver` name the tool limitation beside them; the tag of
  `InstanceResolver`, which changed nothing, goes (E-077).
- Tests carry `#[Test]` and no `test` prefix (§19.8); the PER-CS rule set
  takes its canonical name, `@PER-CS3x0`.
- CI runs KaririCode Devkit 1.9.0 from its release PHAR, checked by
  SHA-256; `composer.json` declares Specification 4.8.1.

### Deprecated

- `ProviderException::invalidConfiguration()`,
  `MiddlewareException::invalidArgument()` and `incompatibleCollaborator()`,
  and `UnexpectedResultException::unexpectedResult()`, which take a text:
  use the named constructor of the rule. All go in 6.0.0.

## [5.0.0] - 2026-12-16

The folders of `src/` follow the project structure of the KaririCode
Specification (§31). No behaviour changes: the moved classes keep their
names and their code, and only their namespaces change.

### Changed

- **Breaking:** only the roles of §31 stay at the top of `src/`
  (`Contract`, `ValueObject`, `Core`, `Configuration`, `Exception`,
  `Event`, `Integration`, `Provider`, plus `Enum` and `Attribute`); the
  folders of the domain move under `Core/`. Update the imports:

  | 4.x | 5.0 |
  |---|---|
  | `KaririCode\EventDispatcher\Async\` | `KaririCode\EventDispatcher\Core\Async\` |
  | `KaririCode\EventDispatcher\Deferred\` | `KaririCode\EventDispatcher\Core\Deferred\` |
  | `KaririCode\EventDispatcher\Middleware\` | `KaririCode\EventDispatcher\Core\Middleware\` |

- The tests mirror the new folders and `tests/` keeps only the three
  suites of §31 with the prelude of the examples and the fixtures and
  support they share (`Fixtures` becomes `Fixture`).
- The lock moves to kariricode/contract 2.16.0 and kariricode/exception
  2.1.10.

### Added

- `tests/Conformance/ProjectStructureTest.php` keeps the folders of
  `src/` and `tests/` to §31, and `NamedArgumentsTest.php` keeps the calls
  to §30, on every run. The one call that stays positional, the
  `histogram()` of the duck-typed metrics collector in
  `ObservabilityBridge`, is listed there with its reason.

## [4.1.1] - 2026-12-16

Declares KaririCode Specification 4.6.0. Nothing in the public API is
added, removed or renamed.

### Changed

- `composer.json` declares KaririCode Specification 4.6.0
  (`extra.kariricode.spec`), and `docs/quality/QD-V460-COMPLIANCE.md`
  records the gates it asks for.
- Every public type carries one tier of Specification §32.3 (`@api` or
  `@internal`); the README gains the Compatibility and Limits sections.
- The PHP examples of the README run in CI (`kcode docs:examples:run`).
- CI runs KaririCode Devkit 1.8.0 with the Specification 4.6 gates
  (`spec:check`, `perf:audit`), installs kcode with a verified checksum
  and pins every action by commit SHA.
- The README follows the KaririCode layout, with one license line.

## [4.1.0] - 2026-11-28

First release in which the package installs from Packagist and its test suite
runs green. 4.0.x required a non-existent package and its fixtures could not
be autoloaded, so none of the 4.0.x behaviour below had ever been executed.
Strict SemVer would call for 5.0.0 because of the breaking changes; 4.1.0 is
used because no 4.0.x release was installable.

The release was prepared in two passes: the review of 2026-09-30 (on PHP
8.4.23), whose lists start at "Breaking" below and compare with 4.0.x, and
the conformance pass of 2026-11-28 to KaririCode Specification V4.3.3,
summarised first.

### Spec V4.3.3 conformance (2026-11-28)

**Breaking**

- `EventDispatcherException` is an interface (it was a non-final
  `\RuntimeException`); `catch (EventDispatcherException $e)` works as before.
  Each exception extends the kariricode/exception base of one
  kariricode/contract family, so the SPL parent follows the family:
  `InvalidListenerException`, `ProviderException` and `MiddlewareException`
  are `\InvalidArgumentException`s, no longer `\RuntimeException`s (ADR-010).
- The integer constants (`InvalidListenerException::NOT_CALLABLE`, ...) are
  gone: `$e->errorCode` is an `EdCode` case, and `getCode()` returns the same
  numbers as before. Messages start with `[ED_81xx]`.
- Factories moved with their family: `resolutionFailed()` to the new
  `ListenerResolutionException` (8121), `eventSubstituted()` and
  `unexpectedResult()` to the new `UnexpectedResultException` (8152, 8154),
  `incompatibleCollaborator()` to `MiddlewareException` (8153).
  `ProviderException::invalidPattern()` takes no argument, and messages no
  longer repeat the rejected pattern or the container's message (the
  container's exception stays in `getPrevious()`).
- `CircuitBreakerBridge`, `RateLimiterBridge` and `ProcessorPipelineBridge`
  take the kariricode/contract types of their role: the resolver returns a
  `Resilience\CircuitBreaker` (`isOpen()`, `execute()`), the limiter is a
  `Resilience\RateLimiter`, the pipeline a `Processor\Processor` (ADR-011).
- Requires `kariricode/contract` ^2.11 and `kariricode/exception` ^2.0.2.

**Fixed**

- `CircuitBreakerBridge` accepted only circuits with `isAvailable()` and
  `call()`, an API kariricode/circuit-breaker 4.0 does not have, so it
  rejected every circuit of that package with 8153.

**Changed**

- The quality gates run through KaririCode Devkit with the root configs:
  `composer check` (PER-CS 3.0, PHPStan max with strict rules and the
  cognitive-complexity rule, Psalm level 1, the complexity budgets of §13,
  the unit, integration and conformance suites, mutation testing with
  MSI ≥ 80 and covered MSI ≥ 95), `composer security` and `composer sbom`
  (ADR-009). `RetryMiddleware`, `ClassDiscoveryBridge` and
  `ConfiguratorBridge` were split to stay within the budgets.
- Type docblocks follow the comment criteria C1–C5 of §17, and the ARFA
  claim is level 1 with P1, P4 and P5 (E-009). Calls with three or more
  arguments name them (§30).

**Added**

- `Exception\EdCode`, `Exception\ListenerResolutionException`,
  `Exception\UnexpectedResultException`.
- `ArfaConformanceTest` (20 executable rules of ARFA 1.3 and Spec V4.3.3) and
  `CodeBlockRegistryTest` (the ED block in CODE-BLOCKS.md of
  kariricode/exception).
- ADR-009 (toolchain), ADR-010 (exceptions), ADR-011 (bridges on the
  contract), SECURITY.md, `docs/quality/QD-V433-COMPLIANCE.md`, the error-code
  table in CONTRIBUTING.md, `tools/` (complexity, SBOM, secret scan) and the
  CI workflow.
- Tests: 284 → 298 (unit 193, integration 66, conformance 39); line coverage
  100%; mutation testing 688 mutants, covered MSI 96.80%.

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
- Bridges threw generic `\RuntimeException`; they now throw coded exceptions
  (8150–8154).

### Added

- `Core\StoppableEvent`, `Core\EventTypeResolver`, `Core\ListenerNameResolver`,
  `Core\SubscriberBinder`, `Core\LazyListener`, `Core\InstanceResolver`.
- `Contract\NamedListener` (property hook `$listenerName`).
- `Exception\MiddlewareException` (8130, 8153) and `Exception\IntegrationException` (8150, 8151).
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
| `new CircuitBreakerMiddleware(...)` | `new CircuitBreakerBridge(static fn(string $l): CircuitBreaker => $registry->get($l))` |
| duck-typed limiter or pipeline passed to a bridge | an implementation of `Resilience\RateLimiter` or `Processor\Processor` |
| `catch (\RuntimeException $e)` around registration | `catch (EventDispatcherException $e)` |
| `InvalidListenerException::NOT_CALLABLE` | `EdCode::ListenerNotCallable` (`->value` for the integer) |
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
