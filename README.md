# KaririCode\EventDispatcher

## 1. Overview

PSR-14 event dispatcher for PHP 8.4+. It adds, on top of plain PSR-14 dispatch:
priorities with type-hierarchy matching, namespace wildcards, PSR-11 lazy
listeners, per-listener middleware, subscribers, attribute- and
configuration-driven registration, after-commit (deferred) dispatch, a
cooperative Fiber scheduler, and optional bridges to other KaririCode packages.

The only runtime dependency is `psr/event-dispatcher`. It is not an event loop
and not a message queue: for non-blocking I/O use `kariricode/async`, for
out-of-process work use `kariricode/queue`.

**ARFA 1.3:** Level 1 (structural) — P1 immutable events, P2 middleware and
provider composition, P3 retry and ecosystem resilience bridges, P4 any object
is an event, P5 stable listener identities and observability hooks.

## 2. Requirements

| Package | Required for |
|---|---|
| PHP >= 8.4 | everything |
| `psr/event-dispatcher` ^1.0 | everything |
| `psr/container` ^2.0 (optional) | `ContainerProvider`, `LazyListener`, container support in the discovery/configuration bridges |
| `psr/log` ^3.0 (optional) | `LoggingMiddleware` |
| `kariricode/circuit-breaker`, `kariricode/rate-limiter`, `kariricode/observability`, `kariricode/processor-pipeline` (optional) | the matching bridge |

## 3. Installation

```bash
composer require kariricode/event-dispatcher
```

## 4. Architecture

```
Core/          EventDispatcher (PSR-14), ListenerProvider, Event, StoppableEvent,
               EventTypeResolver, ListenerNameResolver, SubscriberBinder,
               LazyListener, InstanceResolver
Contract/      ListenerProvider, ListenerMiddleware, EventSubscriber, NamedListener
Provider/      AggregateProvider, CachedProvider, ContainerProvider, WildcardProvider
Middleware/    TimingMiddleware, LoggingMiddleware, RetryMiddleware
Deferred/      DeferredDispatcher (buffer → flush / discard)
Async/         AsyncDispatcher (cooperative Fiber scheduler)
Integration/   CircuitBreakerBridge, RateLimiterBridge, ObservabilityBridge,
               ProcessorPipelineBridge, ClassDiscoveryBridge, ConfiguratorBridge
Attribute/     #[EventListener], #[OnEvent]
Enum/          ListenerPriority
ValueObject/   EventMetadata, DispatchResult, ListenerResult, ListenerTiming
Exception/     EventDispatcherException → InvalidListenerException, ProviderException,
               MiddlewareException, IntegrationException
```

```
dispatch($event)
  └─ provider: listeners for class + parents + interfaces, priority desc
       └─ stopped? → return the event
       └─ middleware (outermost first) → listener($event)
       └─ throwable → propagates unchanged, no further listener runs
  └─ returns the same $event instance
```

## 5. Quick Start

```php
use KaririCode\EventDispatcher\Core\Event;
use KaririCode\EventDispatcher\Core\EventDispatcher;
use KaririCode\EventDispatcher\Core\ListenerProvider;

final readonly class UserRegistered extends Event
{
    public function __construct(
        public int $userId,
        public string $email,
    ) {
        parent::__construct();
    }
}

$dispatcher = new EventDispatcher(new ListenerProvider());

$dispatcher->listen(UserRegistered::class, static function (UserRegistered $event): void {
    echo "Welcome {$event->email}!\n";
}, priority: 100);

$dispatcher->dispatch(new UserRegistered(42, 'walmir@kariricode.org'));
```

Events that listeners may stop extend `StoppableEvent` (mutable flag, so not a
`readonly` class):

```php
use KaririCode\EventDispatcher\Core\StoppableEvent;

final class RouteRequested extends StoppableEvent
{
    public ?string $handler = null;

    public function __construct(public readonly string $path)
    {
        parent::__construct();
    }
}

$dispatcher->listen(RouteRequested::class, static function (RouteRequested $e): void {
    $e->handler = 'UserController::show';
    $e->stopPropagation();                  // later listeners are skipped
});
```

## 6. Features

### 6.1 Priorities and type hierarchy

Higher values run first; equal priorities keep registration order. Listeners
registered for a parent class or an interface receive every matching subtype.

```php
use KaririCode\EventDispatcher\Enum\ListenerPriority;

$dispatcher->listen(UserRegistered::class, $securityGate, ListenerPriority::Critical->weight()); // 256
$dispatcher->listen(UserRegistered::class, $sendEmail);                                           // 0
$dispatcher->listen(DomainEvent::class, $auditLog, ListenerPriority::Monitor->weight());         // -256
```

### 6.2 Subscribers

```php
use KaririCode\EventDispatcher\Contract\EventSubscriber;

final class OrderSubscriber implements EventSubscriber
{
    public function getSubscribedEvents(): array
    {
        return [
            OrderPlaced::class   => ['onPlaced', 100],
            OrderShipped::class  => 'onShipped',
            PaymentFailed::class => [['alert', 10], ['audit', -10]],
        ];
    }
    // public methods onPlaced(), onShipped(), alert(), audit() ...
}

$count = $dispatcher->subscribe(new OrderSubscriber());   // bindings registered
```

Malformed entries or non-public methods throw `InvalidListenerException` at
registration time.

### 6.3 Attribute discovery

```php
use KaririCode\EventDispatcher\Attribute\EventListener;
use KaririCode\EventDispatcher\Attribute\OnEvent;
use KaririCode\EventDispatcher\Integration\ClassDiscoveryBridge;

#[EventListener(UserRegistered::class, priority: 50)]
final class SendWelcomeEmail
{
    public function __invoke(UserRegistered $event): void { /* ... */ }
}

final class NotificationHandler
{
    #[OnEvent(OrderPlaced::class, priority: 10)]
    public function onOrder(OrderPlaced $event): void { /* ... */ }
}

(new ClassDiscoveryBridge($provider, $container))
    ->registerFromClasses([SendWelcomeEmail::class, NotificationHandler::class]);
```

Classes implementing `EventSubscriber` are registered from
`getSubscribedEvents()` as well — no marker attribute needed. One instance per
class is shared by all of its bindings. Interfaces and traits in the list are
ignored and abstract subscribers skipped; unknown classes and targets that are
not callable fail fast.

### 6.4 Wildcards and provider composition

```php
use KaririCode\EventDispatcher\Core\SubscriberBinder;
use KaririCode\EventDispatcher\Provider\AggregateProvider;
use KaririCode\EventDispatcher\Provider\CachedProvider;
use KaririCode\EventDispatcher\Provider\WildcardProvider;

$exact = new ListenerProvider();
$wildcard = new WildcardProvider();
$wildcard->listen('App\Event\User\*', $auditLogger);   // prefix + one trailing '*'

$cached = new CachedProvider(new AggregateProvider($exact, $wildcard));
$dispatcher = new EventDispatcher($cached);
```

Composed providers are read-only from the dispatcher's point of view:
`$dispatcher->listen()` throws `ProviderException` (8123). Register on the
concrete provider — `$exact->listen(...)`, or
`(new SubscriberBinder())->bind($subscriber, $exact)` — before warming up, or
call `$cached->invalidate()` afterwards. `AggregateProvider` does not merge
priorities across providers; it yields them provider by provider.

### 6.5 Per-listener middleware

```php
use KaririCode\EventDispatcher\Middleware\LoggingMiddleware;
use KaririCode\EventDispatcher\Middleware\RetryMiddleware;
use KaririCode\EventDispatcher\Middleware\TimingMiddleware;

$timing = new TimingMiddleware(capacity: 1000);          // ring buffer
$dispatcher->addMiddleware($timing);                     // outermost
$dispatcher->addMiddleware(new LoggingMiddleware($psrLogger));
$dispatcher->addMiddleware(new RetryMiddleware(maxAttempts: 3, baseDelayMs: 100));

$timing->measurements;      // list<ListenerTiming>, oldest first
$timing->totalDurationMs;
```

Retried listeners must be idempotent. The default wait is `usleep()`, which
blocks the worker; under Swoole or an event loop pass a non-blocking wait as
`new RetryMiddleware(sleep: $nonBlockingSleep)` — a `Closure(int $microseconds): void`.
The jitter source is injectable too (`random:`), which makes the schedule
testable.

### 6.6 Deferred (after-commit) dispatch

```php
use KaririCode\EventDispatcher\Deferred\DeferredDispatcher;

$deferred = new DeferredDispatcher($dispatcher);

$deferred->defer(new OrderPlaced('ORD-1', 299.90));   // buffered, no listener runs
$db->commit();
$deferred->flush();                                   // dispatched in FIFO order
// on rollback: $deferred->discard();
```

If a listener fails during `flush()`, the events after it stay buffered and
the throwable propagates. `DeferredDispatcher` is not a PSR-14 dispatcher.

### 6.7 Dispatch results

```php
$result = $dispatcher->dispatchWithResult(new OrderPlaced('ORD-1', 99.90));

foreach ($result->listenerResults as $r) {
    printf("%s: %s (%.2f ms)\n", $r->listenerName,
        $r->succeeded ? 'ok' : $r->error?->getMessage(), $r->durationMs);
}
```

Failures are recorded and the remaining listeners still run — use it only for
fire-and-forget notifications.

### 6.8 Cooperative Fiber dispatch

```php
use KaririCode\EventDispatcher\Async\AsyncDispatcher;

(new AsyncDispatcher($provider))->dispatch($event);
```

Listeners that call `Fiber::suspend()` are interleaved round-robin. This is
not an event loop and gives no I/O concurrency by itself; do not run fibers
owned by Revolt/AMPHP/Swoole here. The first throwable propagates unchanged.

### 6.9 PSR-11 container listeners

```php
use KaririCode\EventDispatcher\Provider\ContainerProvider;

$provider = new ContainerProvider($psrContainer);
$provider->listen(OrderPlaced::class, 'App\Listener\OrderHandler', 'handle', priority: 50);
```

### 6.10 Configuration-driven registration

```php
use KaririCode\EventDispatcher\Integration\ConfiguratorBridge;

(new ConfiguratorBridge($provider, $container))->registerFromConfig([
    'listeners' => [
        UserCreated::class => [
            ['service' => SendWelcomeEmail::class, 'priority' => 100],
            ['service' => AuditLogger::class, 'method' => 'onUserCreated', 'priority' => -10],
        ],
    ],
    'subscribers' => [OrderSubscriber::class],
]);
```

With a container, services are resolved on first dispatch (`LazyListener`).
Malformed entries fail with the offending path in the message.

### 6.11 Ecosystem bridges

Bridges are duck-typed: the sibling packages stay optional, and each bridge
checks its collaborator when constructed. Examples follow the APIs of
CircuitBreaker v4.0.3 and RateLimiter v4.0.3.

```php
use KaririCode\CircuitBreaker\Core\CircuitRegistry;
use KaririCode\CircuitBreaker\Policy\CountBasedPolicy;
use KaririCode\CircuitBreaker\Storage\RedisStorage as CircuitStorage;
use KaririCode\EventDispatcher\Integration\CircuitBreakerBridge;

$registry = new CircuitRegistry(new CircuitStorage($redis), new CountBasedPolicy());

$dispatcher->addMiddleware(new CircuitBreakerBridge(
    static fn (string $listener): object => $registry->circuit('listener:' . $listener),
));
```

```php
use KaririCode\EventDispatcher\Integration\RateLimiterBridge;
use KaririCode\RateLimiter\Algorithm\SlidingWindowAlgorithm;
use KaririCode\RateLimiter\Core\RateLimiter;
use KaririCode\RateLimiter\Storage\RedisStorage as LimitStorage;
use KaririCode\RateLimiter\ValueObject\RateLimitConfiguration;

$limiter = new RateLimiter(
    name: 'listeners',
    algorithm: new SlidingWindowAlgorithm(),
    storage: new LimitStorage($redis),
    config: RateLimitConfiguration::perMinute(100),
);

$dispatcher->addMiddleware(new RateLimiterBridge($limiter));
```

```php
use KaririCode\EventDispatcher\Integration\ObservabilityBridge;
use KaririCode\EventDispatcher\Integration\ProcessorPipelineBridge;

// tracer: startSpan(string, array) returning a span with end()
// metrics: increment(string, array) and histogram(string, float, array)
$dispatcher->addMiddleware(new ObservabilityBridge(tracer: $tracer, metrics: $metrics));

// pipeline: process(object); it may enrich the event in place, never replace it
$dispatcher->addMiddleware(new ProcessorPipelineBridge($pipeline));
```

Open circuits and exhausted limits skip the listener by default; pass
`silentOnOpen: false` / `silentOnLimit: false` to get `IntegrationException`
(8150 / 8151) instead.

## 7. PSR-14 Conformance

| Class | PSR-14 dispatcher | Notes |
|---|---|---|
| `EventDispatcher` | yes | Sequential, same instance returned, propagation checked before each listener, original throwable propagates |
| `DeferredDispatcher` | no | Returns before listeners run (by design) |
| `AsyncDispatcher` | no | Interleaves listeners at suspension points |

All providers treat parent classes and interfaces like the event's own type.
Both rules are covered by `tests/Conformance/Psr14ConformanceTest.php`.

## 8. Error Codes

| Code | Exception | Meaning |
|---|---|---|
| 8110 | `InvalidListenerException` | Listener is not callable |
| 8114 | `InvalidListenerException` | `Class::method` is not a public callable method |
| 8115 | `InvalidListenerException` | Listener class not found |
| 8116 | `InvalidListenerException` | Class does not implement `EventSubscriber` |
| 8117 | `InvalidListenerException` | Malformed subscriber binding |
| 8121 | `ProviderException` | Container failed to resolve a listener service |
| 8122 | `ProviderException` | Invalid wildcard pattern |
| 8123 | `ProviderException` | Provider does not support registration |
| 8124 | `ProviderException` | Invalid listener configuration |
| 8130 | `MiddlewareException` | Invalid middleware option |
| 8150 | `IntegrationException` | Circuit open (`silentOnOpen: false`) |
| 8151 | `IntegrationException` | Rate limit exceeded (`silentOnLimit: false`) |
| 8152 | `IntegrationException` | Pipeline replaced the event object |
| 8153 | `IntegrationException` | Incompatible bridge collaborator |
| 8154 | `IntegrationException` | Unexpected result from a bridge collaborator |

Retired codes (never thrown, not reused): 8100, 8101, 8111–8113, 8120.
Package range: 8100–8199.

## 9. Testing and Quality Gates

```bash
composer test          # PHPUnit: Unit, Integration, Conformance suites
composer analyse       # PHPStan level max + strict rules (phpstan.neon)
composer cs-check      # PHP-CS-Fixer: PSR-12, ordered imports, strict types
composer quality       # all three
```

Results for 4.1.0:

| Gate | Result |
|---|---|
| PHPUnit (PHP 8.4.23 and 8.4.26) | 284 tests, 824 assertions, all passing |
| Line / method coverage (pcov) | 100% (622/622 lines, 109/109 methods) |
| Mutation testing (Infection 0.35.5, `infection.json5`) | 667 mutants, covered MSI 97% (threshold 95) |
| PHPStan level max + strict rules | 0 errors |
| PHP-CS-Fixer | 0 files to fix |

The 19 surviving mutants are equivalent or precision-only (rounding of logged
durations, jitter constants, array re-indexing that is not observable); they
are listed in SPEC-001 §13.

## 10. Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md). Pull requests must pass
`composer quality`.

## 11. Changelog

See [CHANGELOG.md](CHANGELOG.md). 4.1.0 contains breaking changes; the
changelog lists how to upgrade from 4.0.x.

## 12. License

MIT — see [LICENSE](LICENSE).

## 13. About KaririCode

Part of the [KaririCode Framework](https://kariricode.org) ecosystem, built on
the ARFA 1.3 specification and the KaririCode Code Quality Specification V4.0.
