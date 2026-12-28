# KaririCode Event Dispatcher

[![CI](https://github.com/KaririCode-PHP/event-dispatcher/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/event-dispatcher/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/kariricode/event-dispatcher)](https://packagist.org/packages/kariricode/event-dispatcher)
[![PHP](https://img.shields.io/badge/PHP-%5E8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![ARFA](https://img.shields.io/badge/ARFA-1.3%20level%201-blue)](#conformance)
[![ASVS](https://img.shields.io/badge/ASVS-5.0%20level%202-blue)](SECURITY.md)
[![Spec](https://img.shields.io/badge/Spec-4.11.0-blue)](https://github.com/KaririCode-PHP/specification/releases/tag/v4.11.0)

PSR-14 event dispatcher with priorities, wildcard listeners, listener middleware and deferred dispatch.

When one thing happens in an application, several others must follow: a
registration sends an e-mail, writes an audit record and updates a report. If the
code that registers the user calls them all, each new consequence changes that
code. This library lets it announce an event, an object of your own, and runs the
listeners registered for it, in the order you choose. Use it to keep side effects
out of your domain code, to add an audit log over a whole namespace of events, to
let a plugin answer or stop a request, or to announce an order only after its
transaction commits.

It implements PSR-14, needs no framework and no running service, and calls the
listeners in the same process.

## Contents

- [Overview](#overview)
- [Features](#features)
- [Requirements](#requirements)
- [Installation](#installation)
- [Usage](#usage)
- [Priorities and type hierarchy](#priorities-and-type-hierarchy)
- [Subscribers](#subscribers)
- [Attribute discovery](#attribute-discovery)
- [Wildcards and provider composition](#wildcards-and-provider-composition)
- [Per-listener middleware](#per-listener-middleware)
- [Deferred (after-commit) dispatch](#deferred-after-commit-dispatch)
- [Dispatch results](#dispatch-results)
- [Cooperative Fiber dispatch](#cooperative-fiber-dispatch)
- [PSR-11 container listeners](#psr-11-container-listeners)
- [Configuration-driven registration](#configuration-driven-registration)
- [Ecosystem bridges](#ecosystem-bridges)
- [Limits](#limits)
- [Architecture](#architecture)
- [Errors](#errors)
- [Conformance](#conformance)
- [Compatibility](#compatibility)
- [Development](#development)
- [Documentation](#documentation)
- [Security](#security)
- [Contributing](#contributing)
- [Changelog](#changelog)
- [License](#license)

## Overview

An event is any object. Listeners are callables registered for a class, a parent
class or an interface, and a provider finds the ones that match. `dispatch()`
calls them one after the other and returns the same event object, so a listener
answers by changing the event. If a listener throws, the exception reaches the
caller and the listeners after it do not run.

| You want to | Use | See |
|---|---|---|
| react to something that happened, in a fixed order | `listen()` with a priority | [Priorities and type hierarchy](#priorities-and-type-hierarchy) |
| let the first listener that has an answer end the search | `StoppableEvent` | [Usage](#stop-an-event) |
| audit every event of a namespace | `WildcardProvider` | [Wildcards and provider composition](#wildcards-and-provider-composition) |
| announce an event only after the transaction commits | `DeferredDispatcher` | [Deferred dispatch](#deferred-after-commit-dispatch) |
| build a listener only when its event arrives | `ContainerProvider` | [PSR-11 container listeners](#psr-11-container-listeners) |
| log, time or retry every listener without changing it | listener middleware | [Per-listener middleware](#per-listener-middleware) |
| send notifications that must not fail the caller | `dispatchWithResult()` | [Dispatch results](#dispatch-results) |
| declare listeners next to their code or in a configuration file | attributes, subscribers or an array | [Attribute discovery](#attribute-discovery), [Configuration-driven registration](#configuration-driven-registration) |

**Boundaries.** The application defines the events and decides when to dispatch
them. Everything happens in one process and in memory: this is not an event loop
and not a message queue. For non-blocking I/O use
[`kariricode/async`](https://github.com/KaririCode-PHP/async); for work done later
or in another process use
[`kariricode/queue`](https://github.com/KaririCode-PHP/queue).

## Features

- **Dispatch.** Three ways: `dispatch()` follows PSR-14, `dispatchUntil()` stops
  when a condition on the event is true, and `dispatchWithResult()` records each
  failure and goes on. [Dispatch results](#dispatch-results),
  [SPEC-001](docs/spec/SPEC-001.md)
- **Order and matching.** Higher priorities run first; equal ones keep the order
  of registration. A listener of a parent class or interface receives every
  subtype. [Priorities and type hierarchy](#priorities-and-type-hierarchy)
- **Event base classes.** Optional: `Event` (immutable) and `StoppableEvent` add
  an id, a UTC time and optional correlation and causation ids.
  [ADR-007](docs/adr/007-event-base-classes.md)
- **Registration.** Callables, subscribers that declare their own events,
  `#[EventListener]` and `#[OnEvent]` attributes on a list of classes, or a
  configuration array. [Subscribers](#subscribers),
  [Attribute discovery](#attribute-discovery),
  [Configuration-driven registration](#configuration-driven-registration)
- **Providers.** Exact types, namespace prefixes such as `App\Event\User\*`,
  services of a PSR-11 container, several providers joined, and a cache of the
  listeners of each event class.
  [Wildcards and provider composition](#wildcards-and-provider-composition),
  [PSR-11 container listeners](#psr-11-container-listeners)
- **Listener middleware.** Logging through PSR-3, durations, retry with backoff,
  or your own, around each listener.
  [Per-listener middleware](#per-listener-middleware)
- **Stable listener names.** Logs, timings, circuits and limits identify a
  listener by a name that does not change between requests; a wrapper can state the
  name of the listener it wraps.
  [ADR-008](docs/adr/008-listener-identity.md)
- **Deferred dispatch.** Events wait in memory until you flush them, or are
  discarded on rollback. [Deferred dispatch](#deferred-after-commit-dispatch)
- **Cooperative fibers.** Listeners that suspend take turns.
  [Cooperative Fiber dispatch](#cooperative-fiber-dispatch)
- **Resilience and processing.** Optional bridges put a circuit breaker or a rate
  limiter around each listener, or run a processor over the event. They accept any
  implementation of the `kariricode/contract` interfaces.
  [Ecosystem bridges](#ecosystem-bridges)
- **Traces and metrics.** A bridge opens a span and counts each call, through
  objects with the methods it expects. [Ecosystem bridges](#ecosystem-bridges)

## Requirements

| Package | Required for |
|---|---|
| PHP >= 8.4 | everything |
| `psr/event-dispatcher` ^1.0 | everything |
| `kariricode/contract` ^2.11 | the bridge roles (`CircuitBreaker`, `RateLimiter`, `Processor`) and the exception families |
| `kariricode/exception` ^3.0 | the exception bases and `EdCode` |
| `psr/container` ^2.0 (optional) | `ContainerProvider`, `LazyListener`, container support in the discovery/configuration bridges |
| `psr/log` ^3.0 (optional) | `LoggingMiddleware` |
| `kariricode/circuit-breaker`, `kariricode/rate-limiter`, `kariricode/processor-pipeline` (optional) | the matching bridge |

## Installation

```bash
composer require kariricode/event-dispatcher
```

## Usage

Save this as `demo.php` beside `composer.json` and run `php demo.php`. It prints
`Welcome ana@example.com!`.

```php
<?php

declare(strict_types=1);

require 'vendor/autoload.php';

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

$event = new UserRegistered(42, 'ana@example.com');

assert($dispatcher->dispatch($event) === $event);
```

### Stop an event

Events that listeners may stop extend `StoppableEvent` (mutable flag, so not a
`readonly` class):

```php
use KaririCode\EventDispatcher\Core\StoppableEvent;
use KaririCode\EventDispatcher\Core\EventDispatcher;
use KaririCode\EventDispatcher\Core\ListenerProvider;

final class RouteRequested extends StoppableEvent
{
    public ?string $handler = null;

    public function __construct(public readonly string $path)
    {
        parent::__construct();
    }
}

$dispatcher = new EventDispatcher(new ListenerProvider());
$dispatcher->listen(RouteRequested::class, static function (RouteRequested $e): void {
    $e->handler = 'UserController::show';
    $e->stopPropagation();                  // later listeners are skipped
}, priority: 100);
$dispatcher->listen(RouteRequested::class, static function (RouteRequested $e): void {
    $e->handler = 'FallbackController::show';
});

$event = new RouteRequested('/users');
assert($dispatcher->dispatch($event) === $event);
assert($event->handler === 'UserController::show');
```

## Priorities and type hierarchy

Higher values run first; equal priorities keep registration order. Listeners
registered for a parent class or an interface receive every matching subtype.

```php
// illustrative — $securityGate comes from your application or an earlier example
use KaririCode\EventDispatcher\Enum\ListenerPriority;

$dispatcher->listen(UserRegistered::class, $securityGate, ListenerPriority::Critical->weight()); // 256
$dispatcher->listen(UserRegistered::class, $sendEmail);                                           // 0
$dispatcher->listen(DomainEvent::class, $auditLog, ListenerPriority::Monitor->weight());         // -256
```

## Subscribers

```php
// illustrative — shows the exception this call throws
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

## Attribute discovery

```php
// illustrative — $container comes from your application or an earlier example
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

## Wildcards and provider composition

```php
// illustrative — a fragment: it needs the imports of the full example
use KaririCode\EventDispatcher\Core\EventDispatcher;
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

## Per-listener middleware

```php
// illustrative — $psrLogger comes from your application or an earlier example
use KaririCode\EventDispatcher\Core\Middleware\LoggingMiddleware;
use KaririCode\EventDispatcher\Core\Middleware\RetryMiddleware;
use KaririCode\EventDispatcher\Core\Middleware\TimingMiddleware;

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

## Deferred (after-commit) dispatch

```php
// illustrative — OrderPlaced is a class of your application
use KaririCode\EventDispatcher\Core\Deferred\DeferredDispatcher;

$deferred = new DeferredDispatcher($dispatcher);

$deferred->defer(new OrderPlaced('ORD-1', 299.90));   // buffered, no listener runs
$db->commit();
$deferred->flush();                                   // dispatched in FIFO order
// on rollback: $deferred->discard();
```

If a listener fails during `flush()`, the events after it stay buffered and
the throwable propagates. `DeferredDispatcher` is not a PSR-14 dispatcher.

## Dispatch results

```php
// illustrative — OrderPlaced is a class of your application
$result = $dispatcher->dispatchWithResult(new OrderPlaced('ORD-1', 99.90));

foreach ($result->listenerResults as $r) {
    printf("%s: %s (%.2f ms)\n", $r->listenerName,
        $r->succeeded ? 'ok' : $r->error?->getMessage(), $r->durationMs);
}
```

Failures are recorded and the remaining listeners still run — use it only for
fire-and-forget notifications. A provider that cannot supply its listeners, such as
a `ContainerProvider` whose service fails to build, still throws.

## Cooperative Fiber dispatch

```php
// illustrative — $event comes from your application or an earlier example
use KaririCode\EventDispatcher\Core\Async\AsyncDispatcher;

(new AsyncDispatcher($provider))->dispatch($event);
```

Listeners that call `Fiber::suspend()` are interleaved round-robin. This is
not an event loop and gives no I/O concurrency by itself; do not run fibers
owned by Revolt/AMPHP/Swoole here. The first throwable propagates unchanged.
Middleware added to an `EventDispatcher` does not apply here.

## PSR-11 container listeners

```php
// illustrative — $psrContainer comes from your application or an earlier example
use KaririCode\EventDispatcher\Provider\ContainerProvider;

$provider = new ContainerProvider($psrContainer);
$provider->listen(OrderPlaced::class, 'App\Listener\OrderHandler', 'handle', priority: 50);
```

## Configuration-driven registration

```php
// illustrative — $container comes from your application or an earlier example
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
Malformed entries fail with the offending path in the message, and a call
registers all of its entries or none.

A binding (event, service and method) listed twice, or applied by two calls,
registers its listener twice. Pass `refuseRepeats: true` to have it refused
with `ProviderException` instead. Version 6.0.0, not released yet, is planned to
refuse it always ([CHANGELOG](CHANGELOG.md)):

```php
// illustrative — $provider, $container and $config come from your application
$bridge = new ConfiguratorBridge($provider, $container, refuseRepeats: true);
$bridge->registerFromConfig($config);
```

## Ecosystem bridges

The circuit breaker, rate limiter and processor bridges take the
kariricode/contract interfaces of their role, so any implementation works,
the sibling packages included (ADR-011). The contract has no tracer or
metrics interface yet, so ObservabilityBridge checks the method names of its
collaborators when constructed.

```php
use KaririCode\CircuitBreaker\Core\CircuitBreakerRegistry;
use KaririCode\Contract\Resilience\CircuitBreaker;
use KaririCode\EventDispatcher\Integration\CircuitBreakerBridge;

/** @var CircuitBreakerRegistry $registry kariricode/circuit-breaker 4.0 or later */
$dispatcher->addMiddleware(new CircuitBreakerBridge(
    // a circuit name has up to 64 letters, digits, ".", "_" and "-", and a listener name has "\" and ":"
    static fn(string $listener): CircuitBreaker => $registry->get('listener.' . hash('xxh128', $listener)),
));

final readonly class OrderPlaced {}
$dispatcher->listen(OrderPlaced::class, static function (OrderPlaced $event): void { /* send the receipt */ });
$dispatcher->dispatch(new OrderPlaced());
```

```php
// illustrative — $limiter comes from your application or an earlier example
use KaririCode\EventDispatcher\Integration\RateLimiterBridge;

// $limiter: any KaririCode\Contract\Resilience\RateLimiter, such as a
// kariricode/rate-limiter 4.0 RateLimiter
$dispatcher->addMiddleware(new RateLimiterBridge($limiter, keyPrefix: 'listeners'));
```

```php
// illustrative — $tracer comes from your application or an earlier example
use KaririCode\EventDispatcher\Integration\ObservabilityBridge;

// tracer: startSpan(string, array) returning a span with end()
// metrics: increment(string, array) and histogram(string, float, array)
$dispatcher->addMiddleware(new ObservabilityBridge(tracer: $tracer, metrics: $metrics));
```

The tracer and the metrics of `kariricode/observability` 4.0 to 7.0 have the same
method names with other parameters, so they need a small adapter with the
signatures above.

The processor may enrich the event in place, never replace it (ED_8152).
A kariricode/processor-pipeline `Pipeline` implements the port from
processor-pipeline 3.1.0 and goes in directly:

```php
// illustrative — $pipeline comes from your application or an earlier example
use KaririCode\EventDispatcher\Integration\ProcessorPipelineBridge;

$dispatcher->addMiddleware(new ProcessorPipelineBridge($pipeline));
```

With processor-pipeline 3.0, which has `process()` without declaring the
port, wrap the pipeline in a small adapter:

```php
// illustrative — $pipeline comes from your application or an earlier example
use KaririCode\Contract\Processor\Processor;
use KaririCode\EventDispatcher\Integration\ProcessorPipelineBridge;
use KaririCode\ProcessorPipeline\Core\Pipeline\Pipeline;

$dispatcher->addMiddleware(new ProcessorPipelineBridge(new readonly class ($pipeline) implements Processor {
    public function __construct(private Pipeline $pipeline) {}

    public function process(mixed $input): mixed
    {
        return $this->pipeline->process($input);
    }
}));
```

Open circuits and spent limits skip the listener by default; pass
`silentOnOpen: false` / `silentOnLimit: false` to get `IntegrationException`
(ED_8150 / ED_8151) instead.

## Limits

- When a listener fails during `flush()`, the event it was handling leaves the buffer and is not dispatched again; only the events after it stay ([ADR-004](docs/adr/004-deferred-dispatch.md)).
- An open circuit or a spent limit skips the listener without an error by default, so its work for that event is lost. Set `silentOnOpen` or `silentOnLimit` to `false` to be told ([Ecosystem bridges](#ecosystem-bridges)).
- `ObservabilityBridge` does not accept the tracer or the metrics of `kariricode/observability` directly: the constructor takes them, and the first listener call fails with a `TypeError`. Write an adapter ([Ecosystem bridges](#ecosystem-bridges)).
- `AsyncDispatcher` runs no middleware, and when a listener throws, those still suspended do not finish ([ADR-006](docs/adr/006-fiber-async-dispatch.md)).
- Deferred dispatch keeps events in memory: a crash between the commit and the flush loses them. Use a transactional outbox when that matters ([ADR-004](docs/adr/004-deferred-dispatch.md)).
- Fiber dispatch interleaves listeners; a stoppable event stopped after a suspension cannot prevent listeners that already started ([ADR-006](docs/adr/006-fiber-async-dispatch.md)).
- A wildcard is a prefix with exactly one `*`, at the end: `App\Event\User\*` works, `App\*\Created` is refused. There are no regular expressions or mid-name globs ([ADR-003](docs/adr/003-wildcard-patterns.md)).
- Listener return values are discarded: the middleware chain ends in a `void` link ([ADR-002](docs/adr/002-middleware-architecture.md)).

## Architecture

```text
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

```text
dispatch($event)
  └─ provider: listeners for class + parents + interfaces, priority desc
       └─ stopped? → return the event
       └─ middleware (outermost first) → listener($event)
       └─ throwable → propagates unchanged, no further listener runs
  └─ returns the same $event instance
```

## Errors

Every exception carries an `EdCode` case in `$errorCode` (`getCode()` is its
integer), a message that starts with `[ED_81xx]`, and extends the
kariricode/exception base of exactly one kariricode/contract family; all
implement `EventDispatcherException` (ADR-010). Block 8100–8199, prefix ED,
from the ecosystem registry. Each named constructor states one rule and sets
typed data that a handler reads instead of the message — `$className`,
`$method`, `$serviceId`, `$path`, `$middleware`, `$argument`, `$minimum`,
`$role`, `$listener`, `$retryAfter`, `$eventClass`, `$bridge`; SPEC-001 §11
lists the constructors of each code (ADR-012).

| Code | Exception | Family | Meaning |
|---|---|---|---|
| 8110 | `InvalidListenerException` | Configuration | Listener is not callable |
| 8114 | `InvalidListenerException` | Configuration | `Class::method` is not a public callable method |
| 8115 | `InvalidListenerException` | Configuration | Listener class not found |
| 8116 | `InvalidListenerException` | Configuration | Class does not implement `EventSubscriber` |
| 8117 | `InvalidListenerException` | Configuration | Malformed subscriber binding |
| 8121 | `ListenerResolutionException` | ContainerFailure | The container failed to build a listener service |
| 8122 | `ProviderException` | Configuration | Invalid wildcard pattern |
| 8123 | `ProviderException` | Configuration | Provider does not support registration |
| 8124 | `ProviderException` | Configuration | Invalid listener configuration |
| 8130 | `MiddlewareException` | Configuration | Invalid middleware option |
| 8150 | `IntegrationException` | Runtime | Circuit open (`silentOnOpen: false`) |
| 8151 | `IntegrationException` | Runtime | Rate limit spent (`silentOnLimit: false`) |
| 8152 | `UnexpectedResultException` | Protocol | The pipeline replaced the event object |
| 8153 | `MiddlewareException` | Configuration | Incompatible bridge collaborator |
| 8154 | `UnexpectedResultException` | Protocol | Unexpected result from a bridge collaborator |

Retired codes (never thrown, not reused): 8100, 8101, 8111–8113, 8120.

## Conformance

This revision declares KaririCode Specification 4.11.0, ARFA 1.3 level 1 and ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`). Its quality record is [QD-V4110-COMPLIANCE](docs/quality/QD-V4110-COMPLIANCE.md).

The records of earlier versions stay in [docs/quality](docs/quality).

| Standard | Declared in `composer.json` |
|---|---|
| KaririCode Specification | 4.11.0 |
| ARFA | 1.3, level 1 |
| OWASP ASVS | 5.0, level 2 |
| Error codes | ED 8100–8199 |

The ARFA principles of level 1 apply so: P1, the dispatched instance reaches every
listener unchanged; P4, any object is an event and providers match through the PHP
type system; P5, stable listener identities, coded failures and observability
hooks.

### PSR-14 conformance

| Class | PSR-14 dispatcher | Notes |
|---|---|---|
| `EventDispatcher` | yes | Sequential, same instance returned, propagation checked before each listener, original throwable propagates |
| `DeferredDispatcher` | no | Returns before listeners run (by design) |
| `AsyncDispatcher` | no | Interleaves listeners at suspension points |

All providers treat parent classes and interfaces like the event's own type.
Both rules are covered by `tests/Conformance/Psr14ConformanceTest.php`.

The ASVS 5.0 requirements, one by one, with the tests behind them:
[SECURITY.md](SECURITY.md#asvs-50-requirement-map).

## Compatibility

The 43 public types tagged `@api` are covered: within 5.x, a release does not remove or rename a type, a public method, a public property, a constant or an enum case, and does not change a signature in a way that breaks a caller (KaririCode Specification 4.11.0 §32.3). Message texts, performance and cache or serialized formats are not part of the promise.

From 5.3.0 on, `kariricode/exception` 3.x is required. The exception classes and
codes of this package are the same as with 2.x
([evidence](docs/quality/EXCEPTION-3-COMPATIBILITY.md)).

## Development

The tools come from [KaririCode Devkit](https://github.com/KaririCode-PHP/devkit)
(`kcode`), which installs the toolchain pinned in `devkit.php`
([ADR-009](docs/adr/009-toolchain-through-kcode.md)). Install once the release that
[ci.yml](.github/workflows/ci.yml) pins by version and SHA-256, then run the
commands below.

```bash
composer install          # the runtime, from composer.lock
kcode init                # the pinned toolchain, into .kcode/
composer check            # cs-check, phpstan, psalm, complexity, the three suites, mutation
composer security         # validate, audit of both locks, secret scan, fail-closed tests
composer perf-cachegrind  # the instructions of a dispatch, where Valgrind is installed (ADR-012)
```

| Gate (Spec 4.11.0 §29.1) | Command | Budget |
|---|---|---|
| Tests (unit, integration, conformance) | `composer test` | all pass |
| Static analysis | `composer phpstan` · `composer psalm` | level max with strict rules · level 1 |
| Coding standard | `composer cs-check` | PER-CS 3.0 |
| Complexity | `composer complexity` | §13 budgets, empty baseline |
| Mutation testing | `composer mutation` | MSI ≥ 80, covered MSI ≥ 95 |
| Security | `composer security` | audit of the runtime and toolchain locks, secret scan, `fail-closed` tests |
| Algorithmic cost | `composer perf-audit` | no finding outside the baseline (§13.3) |
| Instruction counts | `composer perf-cachegrind` | the dispatch lane within 1% of its baseline (§13.4) |

CI runs them on PHP 8.4, and the suites again on PHP 8.5 with the lowest
dependencies, with `kcode spec:check` and `kcode docs:examples:run`;
`composer perf-cachegrind` needs Valgrind, which CI does not install. The
surviving mutants are equivalent or precision-only (rounding of logged
durations, jitter constants, re-indexing that is not observable); SPEC-001
§13 lists them. The measured results are in
[QD-V480-COMPLIANCE](docs/quality/QD-V480-COMPLIANCE.md).

## Documentation

- [SPEC-001: KaririCode EventDispatcher](docs/spec/SPEC-001.md)
- [Architecture decision records](docs/adr) (12)
- [QD-V480-COMPLIANCE: kariricode/event-dispatcher](docs/quality/QD-V480-COMPLIANCE.md)
- [QD-V460-COMPLIANCE: kariricode/event-dispatcher](docs/quality/QD-V460-COMPLIANCE.md)
- [QD-V433-COMPLIANCE: kariricode/event-dispatcher 4.1.0](docs/quality/QD-V433-COMPLIANCE.md)
- [Compatibility with kariricode/exception 3](docs/quality/EXCEPTION-3-COMPATIBILITY.md): historical: the checks with `kariricode/exception` 2.x and 3.x, before 5.3.0 required 3.x

## Security

Report a vulnerability privately, as [SECURITY.md](SECURITY.md) describes;
please do not open a public issue.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md). Pull requests must pass
`composer check`.

Questions and bug reports go to
[GitHub issues](https://github.com/KaririCode-PHP/event-dispatcher/issues).

## Changelog

See [CHANGELOG.md](CHANGELOG.md). 5.0.0 moves three namespaces under `Core`, and
4.1.0 contains breaking changes too; the changelog lists how to upgrade.

## License

[MIT](https://github.com/KaririCode-PHP/devkit/blob/main/LICENSE) © Walmir Silva / KaririCode Framework
