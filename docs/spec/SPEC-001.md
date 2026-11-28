# SPEC-001: KaririCode EventDispatcher

## Version

4.1.0 — 2026-09-30 (supersedes the 4.0.0 text of 2026-03-01)

## Abstract

PSR-14 event dispatcher for PHP 8.4+ with priority- and type-hierarchy-aware
listener providers, per-listener middleware, deferred and cooperative (Fiber)
dispatch variants, attribute- and configuration-driven registration, and
optional duck-typed bridges to the KaririCode ecosystem. The only runtime
dependency is `psr/event-dispatcher`.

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

Declared in `composer.json` as `extra.arfa = {version: "1.3", level: 1}`.

| Principle | Implementation |
|---|---|
| P1 Immutable State Transformation | `Event` is `abstract readonly`; value objects are `final readonly`; stopping is opt-in (`StoppableEvent`, ADR-007) |
| P2 Reactive Flow Composition | Onion middleware per listener (ADR-002); provider composition (`AggregateProvider`, `CachedProvider`) |
| P3 Adaptive Context Awareness | `RetryMiddleware`; circuit breaking and rate limiting delegated to the ecosystem (ADR-005); `CachedProvider` for persistent workers |
| P4 Protocol Agnosticism | Any PHP object is an event; matching depends only on the type system |
| P5 Continuous Observability | Stable listener identities (ADR-008); `DispatchResult`; `TimingMiddleware`; `ObservabilityBridge` |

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

## 3. Package Inventory (40 source files)

| Directory | Files |
|---|---|
| `Async/` | AsyncDispatcher |
| `Attribute/` | EventListener, OnEvent |
| `Contract/` | EventSubscriber, ListenerMiddleware, ListenerProvider, NamedListener |
| `Core/` | Event, StoppableEvent, EventDispatcher, ListenerProvider, EventTypeResolver, ListenerNameResolver, SubscriberBinder, LazyListener, InstanceResolver |
| `Deferred/` | DeferredDispatcher |
| `Enum/` | ListenerPriority |
| `Exception/` | EventDispatcherException, InvalidListenerException, ProviderException, MiddlewareException, IntegrationException |
| `Integration/` | CircuitBreakerBridge, RateLimiterBridge, ObservabilityBridge, ProcessorPipelineBridge, ClassDiscoveryBridge, ConfiguratorBridge |
| `Middleware/` | LoggingMiddleware, RetryMiddleware, TimingMiddleware |
| `Provider/` | AggregateProvider, CachedProvider, ContainerProvider, WildcardProvider |
| `ValueObject/` | DispatchResult, EventMetadata, ListenerResult, ListenerTiming |

## 4. Type Taxonomy (Spec V4.3.3 §5)

| Kind | Classes |
|---|---|
| Value Object (`readonly`) | Event (abstract), EventMetadata, DispatchResult, ListenerResult, ListenerTiming, LazyListener, EventListener, OnEvent |
| Entity (mutable state behind methods) | StoppableEvent, EventDispatcher (middleware list), ListenerProvider, ContainerProvider, WildcardProvider, CachedProvider, AggregateProvider, DeferredDispatcher, TimingMiddleware, ProcessorPipelineBridge (`WeakMap`) |
| Stateless service | EventTypeResolver, ListenerNameResolver, SubscriberBinder, InstanceResolver, AsyncDispatcher, RetryMiddleware, LoggingMiddleware, CircuitBreakerBridge, RateLimiterBridge, ObservabilityBridge, ClassDiscoveryBridge, ConfiguratorBridge |
| Contract | Contract\ListenerProvider, ListenerMiddleware, EventSubscriber, NamedListener |
| Pure enum | ListenerPriority (`weight()` is behaviour, not a backing value) |

All concrete classes are `final`. The only non-final classes are the
exception base and the two abstract event base classes.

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

Duck-typed; collaborators validated on construction (details in ADR-005).

| Bridge | Collaborator shape | On limit / open | Failure codes |
|---|---|---|---|
| `CircuitBreakerBridge(Closure $circuitResolver, bool $silentOnOpen = true)` | `isAvailable()`, `call(callable)` | skip, or 8150 | 8153 |
| `RateLimiterBridge(object $rateLimiter, string $keyPrefix = 'evt_listener', int $cost = 1, bool $silentOnLimit = true)` | `attempt(string, int)` → `{allowed, retryAfter}` | skip, or 8151 | 8130, 8153, 8154 |
| `ObservabilityBridge(?object $tracer, ?object $metrics)` | `startSpan()` → span with `end()`; `increment()`, `histogram()` | — | 8153, 8154 |
| `ProcessorPipelineBridge(object $pipeline, bool $preProcess = true)` | `process(object)` | — | 8152, 8153 |
| `ClassDiscoveryBridge(ListenerProvider, ?ContainerInterface)` | class names with `#[EventListener]` / `#[OnEvent]` or implementing `EventSubscriber` | — | 8114–8117 |
| `ConfiguratorBridge(ListenerProvider, ?ContainerInterface)` | `['listeners' => ..., 'subscribers' => ...]` | — | 8114–8117, 8124 |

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

All exceptions extend `EventDispatcherException` (a `RuntimeException`).
Listener throwables are never wrapped.

| Code | Constant | Factory | Raised when |
|---|---|---|---|
| 8110 | `InvalidListenerException::NOT_CALLABLE` | `notCallable()` | A provider or container yields a non-callable |
| 8114 | `INVALID_METHOD` | `invalidMethod()` | `Class::method` is not a public callable method |
| 8115 | `CLASS_NOT_FOUND` | `classNotFound()` | Discovery/configuration references a missing class |
| 8116 | `NOT_A_SUBSCRIBER` | `notASubscriber()` | Configured subscriber lacks `EventSubscriber` |
| 8117 | `INVALID_SUBSCRIPTION` | `invalidSubscription()` | Malformed `getSubscribedEvents()` entry |
| 8121 | `ProviderException::RESOLUTION_FAILED` | `resolutionFailed()` | PSR-11 container failed (previous kept) |
| 8122 | `INVALID_PATTERN` | `invalidPattern()` | Wildcard is not `prefix*` |
| 8123 | `REGISTRATION_NOT_SUPPORTED` | `registrationNotSupported()` | `listen()`/`subscribe()` on a read-only provider |
| 8124 | `INVALID_CONFIGURATION` | `invalidConfiguration()` | Malformed configuration entry (path in message) |
| 8130 | `MiddlewareException::INVALID_ARGUMENT` | `invalidArgument()` | Invalid middleware/bridge option |
| 8150 | `IntegrationException::CIRCUIT_OPEN` | `circuitOpen()` | Open circuit, `silentOnOpen: false` |
| 8151 | `RATE_LIMIT_EXCEEDED` | `rateLimitExceeded()` | Denied, `silentOnLimit: false` |
| 8152 | `EVENT_SUBSTITUTED` | `eventSubstituted()` | Pipeline returned a different object |
| 8153 | `INCOMPATIBLE_COLLABORATOR` | `incompatibleCollaborator()` | Duck-typed collaborator lacks a method |
| 8154 | `UNEXPECTED_RESULT` | `unexpectedResult()` | Duck-typed collaborator returned an unexpected value |

**Retired** (declared in 4.0.x, never thrown, must not be reused): 8100, 8101,
8111, 8112, 8113, 8120. **Reserved:** 8100–8109 dispatcher, 8140–8149
deferred/async.

Ecosystem allocation: AsyncPrimitives 1000–1499, EventLoop 2000–2499, Async
3000–3049, Queue 4000–4099, CircuitBreaker 7100–7199, **EventDispatcher
8100–8199**, Observability 8200–8249, RateLimiter 8300–8399.

---

## 12. Language Features Used (PHP >= 8.4 required)

| Feature | Since | Where |
|---|---|---|
| Property hooks, incl. interface properties | 8.4 | `NamedListener::$listenerName`, `TimingMiddleware::$measurements`, `$totalDurationMs` |
| Closure names `{closure:…}` | 8.4 | `ListenerNameResolver` |
| Typed class constants | 8.3 | Exception codes (`public const int …`) |
| `readonly` classes | 8.2 | Event, value objects, stateless services, attributes |
| Pure enums | 8.1 | `ListenerPriority` |
| Fibers | 8.1 | `AsyncDispatcher` |
| `new` in initialisers | 8.1 | Default collaborators (`EventTypeResolver`, `ListenerNameResolver`, `SubscriberBinder`) |
| `WeakMap` | 8.0 | `ProcessorPipelineBridge` pre-processing registry |
| Repeatable attributes | 8.0 | `#[EventListener]`, `#[OnEvent]` |

---

## 13. Quality Gates

| Gate | Command | Result (2026-09-30) |
|---|---|---|
| Tests | `composer test` | 284 tests, 824 assertions, all passing on PHP 8.4.23 and 8.4.26 (Unit 193, Integration 75, Conformance 16) |
| Coverage | `php -d pcov.enabled=1 vendor/bin/phpunit --coverage-text` | 100% lines (622/622), 100% methods (109/109), 35/35 classes |
| Mutation testing | `infection --threads=max` (`infection.json5`, `minCoveredMsi: 95`) | Infection 0.35.5: 667 mutants, 642 killed, 1 error, 5 time-outs, 19 survivors — covered MSI 97% |
| Static analysis | `composer analyse` (`phpstan.neon`: level max + strict rules, `src/`) | 0 errors |
| Code style | `composer cs-check` (PSR-12, alphabetical imports, no unused imports, strict types) | 0 of 83 files to fix |
| Section markers | 72 characters | 29 of 29 |
| Per-file references | ARFA 1.3, Spec V4.3.3, `@see` URL | 40 of 40 files |
| Antipatterns | `toArray`, `fromArray`, `jsonSerialize`, tautological docs, `inheritDoc`, getters, generic exceptions | 0 |

Surviving mutants, reviewed and accepted as equivalent or precision-only:

| Location | Mutation | Why it survives |
|---|---|---|
| `LoggingMiddleware` (8) | `round($ms, 3)` → 2/4 decimals, `floor`, `ceil` | Precision of a wall-clock value; not deterministic without a clock abstraction |
| `RetryMiddleware` default `random` (3) | `mt_getrandmax() + 1` → `+0`, `+2`, `-1` | Jitter range changes by less than 1e-9 |
| `RetryMiddleware::backoff()` (2) | `round` → `floor` / `ceil` | Sub-microsecond difference |
| `ListenerProvider` (2) | drop `array_values()` in `remove()`; reset sequence to -1 in `clear()` | Keys and absolute sequence values are never observable; only relative order is |
| `AggregateProvider` (1) | drop `array_values()` in the constructor | Same as above |
| `ProcessorPipelineBridge` (1) | `WeakMap` value `true` → `false` | `isset()` is true for `false` |
| `TimingMiddleware` (1) | remove `return` while the ring is filling | The cursor mirrors the fill level, so the overwrite is a no-op |
| `CachedProvider` (1) | remove `return` after clearing the whole cache | `unset($cache[null])` is a no-op |

The time-outs are mutants that turn the fiber scheduling loop into an
infinite loop and the error is a mutant that makes PHP fail; Infection counts
both as detected.

Test layout: `tests/Unit` (20 files), `tests/Integration` (7),
`tests/Conformance` (1), `tests/Fixtures` (15, one class per file — the 4.0.x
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
