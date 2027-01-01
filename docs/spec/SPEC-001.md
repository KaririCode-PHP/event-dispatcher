# SPEC-001: KaririCode EventDispatcher

## Version

4.1.0 — 2026-11-28 (supersedes the 4.1.0 review text of 2026-09-30 and the
4.0.0 text of 2026-03-01)

## Abstract

PSR-14 event dispatcher for PHP 8.4+ with priority- and type-hierarchy-aware
listener providers, per-listener middleware, deferred and cooperative (Fiber)
dispatch variants, attribute- and configuration-driven registration, and
optional bridges to the KaririCode ecosystem, typed on kariricode/contract
where the contract defines the role. The runtime dependencies are
`psr/event-dispatcher`, `kariricode/contract` and `kariricode/exception`,
which builds on the contract alone.

---

## 1. Scope

**In scope:** synchronous PSR-14 dispatch; listener registration by type,
namespace wildcard or PSR-11 service; subscribers; listener middleware;
buffering for after-commit dispatch; cooperative interleaving of listeners
that suspend themselves; bridges to circuit breaking, rate limiting,
observability, processing pipelines, class discovery and configuration.

**Out of scope:** event loops and non-blocking I/O (kariricode/async,
kariricode/eventloop), message queues (kariricode/queue), event persistence
and event sourcing. The unused `EventStore` contract and `DispatchMode` enum
(which advertised a non-existent "Queued" mode) were removed in 4.1.0.

---

## 2. Conformance

### 2.1 ARFA 1.3 — Level 1 (structural)

Declared in `composer.json` as `extra.kariricode.arfa = {version: "1.3",
level: 1}`, with `asvs` 5.0 level 2, `spec` 4.11.0 and the error-code range
ED 8100–8199.

| Principle | Implementation |
|---|---|
| P1 Immutable State Transformation | `Event` is `abstract readonly`; value objects are `final readonly`; stopping is opt-in (`StoppableEvent`, ADR-007); every listener receives the same instance |
| P4 Protocol Agnosticism | Any PHP object is an event; matching depends only on the type system |
| P5 Continuous Observability | Stable listener identities (ADR-008); coded exceptions (ADR-010); `DispatchResult`; `TimingMiddleware`; `ObservabilityBridge` |
| P2, P3 | Not claimed: a level 1 (structural) component; the Specification reserves them for level 2 runtimes (E-009). The middleware chain (ADR-002), `RetryMiddleware` and the resilience bridges (ADR-011) exist, unclaimed |

### 2.2 PSR-14

`EventDispatcher` is the package's PSR-14 dispatcher. `DeferredDispatcher` and
`AsyncDispatcher` deliberately do **not** implement `EventDispatcherInterface`
since 4.1.0, because they cannot honour it (ADR-004, ADR-006).

| PSR-14 requirement | `EventDispatcher` | `DeferredDispatcher` | `AsyncDispatcher` |
|---|---|---|---|
| Listeners called synchronously, in provider order | yes | via inner dispatcher at `flush()` | no — interleaves at suspension points |
| Returns the same event instance | yes | `flush()` returns inner results | yes |
| Does not return before all listeners ran | yes | no — `defer()` buffers | yes |
| `isPropagationStopped()` checked before each listener | yes | via inner dispatcher | before each listener *starts* |
| Throwable blocks further listeners and propagates unchanged | yes | propagates from `flush()` | yes (since 4.1.0) |
| Listener return values ignored | yes | via inner dispatcher | yes |

| Provider | Parent classes and interfaces treated like the event's own type |
|---|---|
| `ListenerProvider` | yes |
| `ContainerProvider` | yes (since 4.1.0; exact class only before) |
| `WildcardProvider` | yes — prefix tested against every type (since 4.1.0) |
| `AggregateProvider`, `CachedProvider` | inherit from the composed providers |

Verified by `tests/Conformance/Psr14ConformanceTest.php`, including a data
provider that runs the parent-type rule against every provider.

---

## 3. Package Inventory (43 source files)

| Directory | Files |
|---|---|
| `Attribute/` | EventListener, OnEvent |
| `Contract/` | EventSubscriber, ListenerMiddleware, ListenerProvider, NamedListener |
| `Core/` | Event, StoppableEvent, EventDispatcher, ListenerProvider, EventTypeResolver, ListenerNameResolver, SubscriberBinder, LazyListener, InstanceResolver |
| `Core/Async/` | AsyncDispatcher |
| `Core/Deferred/` | DeferredDispatcher |
| `Core/Middleware/` | LoggingMiddleware, RetryMiddleware, TimingMiddleware |
| `Enum/` | ListenerPriority |
| `Exception/` | EdCode, EventDispatcherException (interface), InvalidListenerException, ProviderException, MiddlewareException, ListenerResolutionException, IntegrationException, UnexpectedResultException |
| `Integration/` | CircuitBreakerBridge, RateLimiterBridge, ObservabilityBridge, ProcessorPipelineBridge, ClassDiscoveryBridge, ConfiguratorBridge |
| `Provider/` | AggregateProvider, CachedProvider, ContainerProvider, WildcardProvider |
| `ValueObject/` | DispatchResult, EventMetadata, ListenerResult, ListenerTiming |

## 4. Type Taxonomy (Spec V4.3.3 §5)

| Kind | Classes |
|---|---|
| Value Object (`readonly`) | Event (abstract), EventMetadata, DispatchResult, ListenerResult, ListenerTiming, LazyListener, EventListener, OnEvent |
| Entity (mutable state behind methods) | StoppableEvent, EventDispatcher (middleware list), ListenerProvider, ContainerProvider, WildcardProvider, CachedProvider, AggregateProvider, DeferredDispatcher, TimingMiddleware, ProcessorPipelineBridge (`WeakMap`) |
| Stateless service | EventTypeResolver, ListenerNameResolver, SubscriberBinder, InstanceResolver, AsyncDispatcher, RetryMiddleware, LoggingMiddleware, CircuitBreakerBridge, RateLimiterBridge, ObservabilityBridge, ClassDiscoveryBridge, ConfiguratorBridge |
| Contract | Contract\ListenerProvider, ListenerMiddleware, EventSubscriber, NamedListener, Exception\EventDispatcherException |
| Pure enum | ListenerPriority (`weight()` is behaviour, not a backing value) |
| Backed enum | EdCode (int, implements kariricode/exception `ErrorCode`) |
| Exception | the six final exceptions of section 11 |

All concrete classes are `final` (`ArfaConformanceTest::concreteClassesAreFinal`);
the only non-final classes are the two abstract event base classes.

---

## 5. Contracts

```php
interface ListenerProvider extends Psr\EventDispatcher\ListenerProviderInterface
{
    public function listen(string $eventName, callable $listener, int $priority = 0): void;
    public function remove(string $eventName, callable $listener): bool;
    public function listenerCount(?string $eventName = null): int;
    public function clear(?string $eventName = null): void;
}

interface ListenerMiddleware
{
    public function process(object $event, string $listener, \Closure $next): void;
}

interface EventSubscriber
{
    /** @return array<string, string|array<int, mixed>> */
    public function getSubscribedEvents(): array;
}

interface NamedListener
{
    public string $listenerName { get; }
}
```

Subscriber shapes: `'method'`, `['method', int]`, `[['method', int], ...]`.
Malformed entries raise `InvalidListenerException::invalidSubscription()`.

---

## 6. Core

### 6.1 EventDispatcher

| Member | Semantics |
|---|---|
| `__construct(ListenerProviderInterface $provider, ...)` | Any PSR-14 provider (4.0.x required the package's own contract, so four of its five providers raised a TypeError) |
| `public readonly ListenerProviderInterface $provider` | Replaces `getProvider()` |
| `dispatch(object): object` | PSR-14 dispatch |
| `dispatchWithResult(object): DispatchResult` | Records every listener outcome; failures do not stop later listeners (not PSR-14 error handling, by design) |
| `dispatchUntil(object, Closure(object): bool): object` | Stops after the first listener for which the condition over the event is true |
| `listen(string, callable, int): void` | Needs a `Contract\ListenerProvider`, else `ProviderException` 8123 |
| `subscribe(EventSubscriber): int` | Same requirement; returns the number of bindings |
| `addMiddleware(ListenerMiddleware): void` | First added = outermost |

Listeners returned by a provider are checked with `is_callable()`; a
non-callable raises `InvalidListenerException::notCallable()` (8110) before any
middleware runs.

### 6.2 Event model (ADR-007)

`Event` — `abstract readonly`, carries `EventMetadata`; subclasses are
`final readonly class`. `StoppableEvent` — mutable flag plus
`stopPropagation()`; subclasses declare `public readonly` data.

### 6.3 Resolution helpers

| Class | Role |
|---|---|
| `EventTypeResolver` | `[class, parents…, interfaces…]` of an event |
| `ListenerNameResolver` | Stable identity per listener (ADR-008) |
| `SubscriberBinder` | Single parser of subscriber shapes |
| `LazyListener` | PSR-11 service resolved on first invocation; identity `serviceId::method` |
| `InstanceResolver` | Container first (`has()`), else no-argument constructor; unknown class → 8115 |

---

## 7. Providers

| Provider | Matching | Ordering | Notes |
|---|---|---|---|
| `ListenerProvider` | Class, parents, interfaces | Priority desc, FIFO | Registration + removal + counting |
| `ContainerProvider` | Class, parents, interfaces | Priority desc, FIFO | Services fetched lazily during iteration; container errors → 8121; non-callable service → 8114 |
| `WildcardProvider` | `prefix*` against every type name; `*` = all | Priority desc, FIFO | One `*`, trailing, else 8122 |
| `AggregateProvider` | Delegates | Provider order | Priorities are not merged across providers |
| `CachedProvider` | Delegates, memoised per event class | Delegates | Valid only for class-determined inner providers; `invalidate()` after changes; `freeze()` makes it read-only |

---

## 8. Middleware

| Middleware | Behaviour |
|---|---|
| `TimingMiddleware(int $capacity = 1000)` | Ring buffer of `ListenerTiming`; `$measurements` (oldest first) and `$totalDurationMs` are property hooks; records failures too |
| `LoggingMiddleware(LoggerInterface, ...)` | PSR-3 start/finish/failure entries; always rethrows |
| `RetryMiddleware(int $maxAttempts = 3, int $baseDelayMs = 100, float $multiplier = 2.0, ?Closure $retryable = null, ?Closure $sleep = null, ?Closure $random = null)` | Delay `base × multiplier^(n-1)` × (0.5 + random()) with random() in [0, 1); `$sleep(int $microseconds)` defaults to blocking `usleep()`, `$random()` to `mt_rand()`; options validated (8130) |

Circuit breaking and rate limiting are bridges (section 9);
`CircuitBreakerMiddleware` was removed in 4.1.0.

---

## 9. Integration Bridges

The circuit, limiter and processor bridges take the kariricode/contract types
of their roles (ADR-011); `ObservabilityBridge` is duck-typed until the
contract defines tracing ports, and checks the method names of its
collaborators (ADR-005). It accepts the tracer and the metrics of
kariricode/observability 4.0 or later as they are: the declared parameters of
`startSpan()`, `increment()` and `setStatus()` tell the two shapes apart.

| Bridge | Collaborator | On limit / open | Failure codes |
|---|---|---|---|
| `CircuitBreakerBridge(Closure $circuitResolver, bool $silentOnOpen = true)` | resolver `Closure(string): Resilience\CircuitBreaker`; `isOpen()`, `execute(callable)` | skip, or 8150 | 8153 (resolver returned another type) |
| `RateLimiterBridge(Resilience\RateLimiter $rateLimiter, string $keyPrefix = 'evt_listener', int $cost = 1, bool $silentOnLimit = true)` | `attempt(string, int)` → `RateLimitDecision` (`$allowed`, `$retryAfter`) | skip, or 8151 | 8130 (`cost` < 1) |
| `ObservabilityBridge(?object $tracer = null, ?object $metrics = null)` | `startSpan(string, array)` → span with `end()`; `increment(string, array)`, `histogram(string, float, array)`; or the `Tracer` and `MetricCollector` of kariricode/observability | — | 8153, 8154 |
| `ProcessorPipelineBridge(Processor\Processor $pipeline, bool $preProcess = true)` | `process(mixed): mixed`, same instance or no object back | — | 8152 |
| `ClassDiscoveryBridge(ListenerProvider, ?ContainerInterface)` | class names with `#[EventListener]` / `#[OnEvent]` or implementing `EventSubscriber` | — | 8114–8117 |
| `ConfiguratorBridge(ListenerProvider, ?ContainerInterface, SubscriberBinder, bool $refuseRepeats = false)` | `['listeners' => ..., 'subscribers' => ...]` | — | 8114–8117, 8124 |

Observability metrics: `event.listener.invocations`, `event.listener.duration`
(ms) and `event.listener.errors`, labelled `event` and `listener`; span name
`event.listener` with attributes `event.class` and `listener.name`.

---

## 10. Dispatch Variants

| Variant | Execution | PSR-14 dispatcher | Error behaviour |
|---|---|---|---|
| `EventDispatcher::dispatch()` | Sequential, with middleware | yes | Original throwable propagates |
| `EventDispatcher::dispatchWithResult()` | Sequential, with middleware | — | Captured in `ListenerResult` |
| `DeferredDispatcher::defer()` / `flush()` | Buffer, then inner dispatcher in FIFO order | no | Remainder re-queued, throwable propagates |
| `AsyncDispatcher::dispatch()` | Fibers, round-robin at suspension points | no | First throwable propagates; suspended fibers released |
| `AsyncDispatcher::dispatchWithResult()` | Fibers, one listener at a time | — | Captured in `ListenerResult` |

---

## 11. Error Model

Every exception implements `EventDispatcherException` and extends the
kariricode/exception base of exactly one kariricode/contract family
(ADR-010): `catch (EventDispatcherException $e)` catches all of them, and a
family interface (`KaririCode\Contract\Exception\Configuration`, ...)
catches them across components. `$e->errorCode` is an `EdCode` case,
`getCode()` its integer, and every message starts with `[ED_<code>]`.
Messages name classes, methods, listeners, service ids and configuration
paths, never event data or configuration values. Listener throwables are
never wrapped.

| Code | `EdCode` case | Exception (family) | Factory | Raised when |
|---|---|---|---|---|
| 8110 | `ListenerNotCallable` | `InvalidListenerException` (Configuration) | `notCallable()` | A provider or container yields a non-callable |
| 8114 | `InvalidListenerMethod` | `InvalidListenerException` | `invalidMethod()` | `Class::method` is not a public callable method |
| 8115 | `ListenerClassNotFound` | `InvalidListenerException` | `classNotFound()` | Discovery or configuration references a missing class |
| 8116 | `NotASubscriber` | `InvalidListenerException` | `notASubscriber()` | Configured subscriber lacks `EventSubscriber` |
| 8117 | `InvalidSubscription` | `InvalidListenerException` | `invalidSubscription()` | Malformed `getSubscribedEvents()` entry |
| 8121 | `ListenerResolutionFailed` | `ListenerResolutionException` (ContainerFailure) | `resolutionFailed()` | PSR-11 container failed (its exception in `getPrevious()`) |
| 8122 | `InvalidPattern` | `ProviderException` (Configuration) | `invalidPattern()` | Wildcard is not `prefix*` |
| 8123 | `RegistrationNotSupported` | `ProviderException` | `registrationNotSupported()` | `listen()`/`subscribe()` on a provider without registration |
| 8124 | `InvalidConfiguration` | `ProviderException` | `listenersNotAnArray()`, `subscribersNotAList()`, `bindingsNotAList()`, `bindingMalformed()`, `subscriberNotAClassName()` | Malformed configuration entry (path in message and in `$path`) |
| 8130 | `InvalidMiddlewareArgument` | `MiddlewareException` (Configuration) | `argumentBelowMinimum()` | Middleware or bridge option below its minimum |
| 8150 | `CircuitOpen` | `IntegrationException` (Runtime) | `circuitOpen()` | Open circuit, `silentOnOpen: false` |
| 8151 | `RateLimitExceeded` | `IntegrationException` | `rateLimitExceeded()` | Denied, `silentOnLimit: false` |
| 8152 | `EventSubstituted` | `UnexpectedResultException` (Protocol) | `eventSubstituted()` | Pipeline returned a different object |
| 8153 | `IncompatibleCollaborator` | `MiddlewareException` | `tracerWithoutStartSpan()`, `metricsWithoutIncrementAndHistogram()`, `notACircuitBreaker()` | Collaborator of the wrong type or without a required method |
| 8154 | `UnexpectedResult` | `UnexpectedResultException` | `spanWithoutEnd()` | The tracer returned a span without `end()` |

Each named constructor states one rule and sets the typed data a handler reads instead of the message: `$listenerType`, `$className`, `$method`, `$eventName`, `$serviceId`, `$providerClass`, `$path`, `$middleware`, `$argument`, `$minimum`, `$role`, `$listener`, `$retryAfter`, `$eventClass`, `$returnedType`, `$bridge` (ADR-012). `invalidConfiguration()`, `invalidArgument()`, `incompatibleCollaborator()` and `unexpectedResult()`, which take a text, are deprecated and go in 6.0.0.

**Retired** (declared in 4.0.x, never thrown, must not be reused): 8100, 8101,
8111, 8112, 8113, 8120. **Reserved sub-ranges:** 8100–8109 dispatcher,
8140–8149 deferred/async. `CodeBlockRegistryTest` checks the layout and the
package's row in CODE-BLOCKS.md of kariricode/exception, the ecosystem's
registry of record (block 8100–8199, prefix ED).

---

## 12. Language Features Used (PHP >= 8.4 required)

| Feature | Since | Where |
|---|---|---|
| Property hooks, incl. interface properties | 8.4 | `NamedListener::$listenerName`, `TimingMiddleware::$measurements`, `$totalDurationMs` |
| Closure names `{closure:…}` | 8.4 | `ListenerNameResolver` |
| Member access on `new` without parentheses | 8.4 | `InstanceResolver` |
| `#[\Override]` | 8.3 | `EdCode`, `CircuitBreakerBridge`, `RateLimiterBridge`, `ProcessorPipelineBridge` |
| `readonly` classes | 8.2 | Event, value objects, stateless services, attributes |
| Enums | 8.1 | `ListenerPriority` (pure), `EdCode` (int-backed) |
| Fibers | 8.1 | `AsyncDispatcher` |
| `new` in initialisers | 8.1 | Default collaborators (`EventTypeResolver`, `ListenerNameResolver`, `SubscriberBinder`) |
| `WeakMap` | 8.0 | `ProcessorPipelineBridge` pre-processing registry |
| Repeatable attributes | 8.0 | `#[EventListener]`, `#[OnEvent]` |

---

## 13. Quality Gates

Every gate runs through KaririCode Devkit with the root configs (ADR-009);
`composer check` runs the first seven in order. The full record is
[QD-V433-COMPLIANCE](../quality/QD-V433-COMPLIANCE.md).

| Gate | Command | Result (2026-11-28, PHP 8.4.28) |
|---|---|---|
| Tests | `composer test` | 298 tests: unit 193, integration 66, conformance 39 |
| Coverage | PCOV, suites `unit` and `integration` | 100 % of lines (593/593), methods (125/125) and classes (38/38) |
| Mutation testing | `composer mutation` (`infection.json5`: MSI ≥ 80, covered MSI ≥ 95) | Infection 0.35.5: 688 mutants, 660 killed, 6 time-outs, 22 escaped — MSI and covered MSI 96.80 % |
| PHPStan | `composer phpstan` (level max, strict rules, cognitive complexity ≤ 15, `src`) | 0 errors |
| Psalm | `composer psalm` (error level 1, no baseline) | 0 errors, 98.6535 % of types inferred |
| Code style | `composer cs-check` (PER-CS 3.0) | 0 of 95 files to fix |
| Complexity | `composer complexity` (cyclomatic ≤ 10, nesting ≤ 3, parameters ≤ 4) | 131 methods, empty baseline |
| Conformance | `composer test-conformance` | `ArfaConformanceTest` 20 rules, `CodeBlockRegistryTest` 3, `Psr14ConformanceTest` 16 |
| Security | `composer security` | manifest and lock valid, no advisories in either lock, 0 secrets |
| SBOM | `composer sbom` | CycloneDX 1.5: 3 runtime, 117 development components |

Surviving mutants, reviewed and accepted as equivalent or precision-only:

| Location | Mutation | Why it survives |
|---|---|---|
| `LoggingMiddleware` (8) | `round($ms, 3)` → 2/4 decimals, `floor`, `ceil` | Precision of a wall-clock value; not deterministic without a clock abstraction |
| `RetryMiddleware` default `random` (3) | `mt_getrandmax() + 1` → `+0`, `+2`, `-1` | Jitter range changes by less than 1e-9 |
| `RetryMiddleware::backoff()` (2) | `round` → `floor` / `ceil` | Sub-microsecond difference |
| `RetryMiddleware::backoff()` (2) | `(float)` casts removed | `int × float` and `int / float` are floats already |
| `ListenerNameResolver` (1) | default `match` arm removed | A callable is an object, an array or a string; the arm is unreachable |
| `ListenerProvider` (2) | drop `array_values()` in `remove()`; reset sequence to -1 in `clear()` | Keys and absolute sequence values are never observable; only relative order is |
| `AggregateProvider` (1) | drop `array_values()` in the constructor | Same as above |
| `ProcessorPipelineBridge` (1) | `WeakMap` value `true` → `false` | `isset()` is true for `false` |
| `TimingMiddleware` (1) | remove `return` while the ring is filling | The cursor mirrors the fill level, so the overwrite is a no-op |
| `CachedProvider` (1) | remove `return` after clearing the whole cache | `unset($cache[null])` is a no-op |

The time-outs are mutants that make a loop endless: three in the fiber
scheduling loop of `AsyncDispatcher`, three in the retry loop of
`RetryMiddleware`. Infection counts them as detected.

Test layout: `tests/Unit` (20 files), `tests/Integration` (7),
`tests/Conformance` (3), `tests/Fixture` (19, one class per file — the 4.0.x
single fixtures file broke PSR-4 autoloading and the suite never ran).

---

## 14. ADR Index

| ADR | Title |
|---|---|
| [001](../adr/001-priority-ordering.md) | Listener Priority Ordering |
| [002](../adr/002-middleware-architecture.md) | Per-Listener Middleware Architecture |
| [003](../adr/003-wildcard-patterns.md) | Namespace Wildcard Pattern Matching |
| [004](../adr/004-deferred-dispatch.md) | Deferred Event Dispatch |
| [005](../adr/005-ecosystem-bridges.md) | Ecosystem Integration Bridges |
| [006](../adr/006-fiber-async-dispatch.md) | Cooperative Fiber Dispatch |
| [007](../adr/007-event-base-classes.md) | Immutable Event and Opt-in StoppableEvent |
| [008](../adr/008-listener-identity.md) | Stable Listener Identity |
| [009](../adr/009-toolchain-through-kcode.md) | Quality Gates through KaririCode Devkit, with the Root Configs |
| [010](../adr/010-exceptions-on-the-family-bases.md) | Exceptions on the kariricode/exception Bases, Codes in EdCode |
| [011](../adr/011-bridges-on-the-contract.md) | Resilience and Processor Bridges on kariricode/contract |
| [012](../adr/012-specification-4.8.1-failures-and-a-dispatch-lane.md) | Specification 4.8.1: One Rule per Named Constructor, Typed Failure Data, a Dispatch Lane |
