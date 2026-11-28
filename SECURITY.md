# Security Policy — kariricode/event-dispatcher

Part of the KaririCode Framework. Security baseline: OWASP ASVS 5.0, target
level 2 (`extra.kariricode.asvs` in `composer.json`), KaririCode
Specification V4.3.3 §20–§24 and §32.

## Reporting a vulnerability

E-mail **walmir.silva@kariricode.org** with a description, the affected
version and a minimal reproduction. Do not open a public issue for
vulnerabilities. The fix timeline is agreed per report.

## Supported Versions

| Version | Status |
|---|---|
| 4.1.0 | Release pending (see `docs/quality/QD-V433-COMPLIANCE.md`) |
| < 4.1 | Not supported: no 4.0.x release could be installed (it required a non-existent package) |

## Threat Model

The dispatcher runs in the application's process and calls the
application's own code. It is not a sandbox: a listener runs with the
privileges of the process, and an event is whatever object the application
builds. The trust boundaries are the inputs that decide *which* code runs:

```
listener configuration ──► ConfiguratorBridge ─┐
class lists (discovery) ──► ClassDiscoveryBridge ┼─► providers ──► EventDispatcher ──► middleware ──► listener
PSR-11 container ─────────► LazyListener ───────┘                         │
                                                       bridges: circuit, limiter, processor, tracer/metrics
```

| Threat | Control in this package | Residual risk | ASVS 5.0 |
|---|---|---|---|
| Configuration that names arbitrary classes | `ConfiguratorBridge` and `ClassDiscoveryBridge` build only classes that exist, through the container or a no-argument constructor; subscribers must implement `EventSubscriber`, methods must be public and callable; a malformed entry fails at boot with its path (ED_8114–8117, ED_8124), never skipped | Whoever writes the listener configuration chooses which autoloadable classes are built and their constructors run: treat it as code, never build it from request data | V13 Configuration, V15.3 Defensive Coding |
| Pattern injection in wildcard listeners | `WildcardProvider` accepts only `prefix*` (one trailing `*`, ED_8122) and matches with `str_starts_with()`; no regular expression is built from a pattern | A broad prefix (`App\*`) subscribes a listener to every event under it, by design | V15.3 Defensive Coding |
| Event substitution or loss between listeners | Every listener receives the same instance (PSR-14, `Psr14ConformanceTest`); `ProcessorPipelineBridge` refuses a replaced event (ED_8152); `DeferredDispatcher::flush()` re-queues the remainder after a failure | Listeners can still change mutable events in place; `StoppableEvent` is the only mutable base class (ADR-007) | V15.3 Defensive Coding |
| One listener exhausting another's quota or circuit | Each listener has a stable identity (ADR-008); rate-limit keys are `rawurlencode()`d, so `A\B::c` and `A_B::c` no longer share a bucket; circuits are resolved per listener name | Closures defined on the same line share an identity; name them through `NamedListener` when that matters | V2.4 Anti-automation |
| Resource exhaustion in long-running workers | `TimingMiddleware` keeps a fixed-size ring buffer (`capacity`); `RetryMiddleware` validates its options (ED_8130) and accepts a non-blocking `sleep`; `CachedProvider` memoises per event class | `DeferredDispatcher` buffers without a bound: flush or discard it per unit of work; the default retry wait is a blocking `usleep()` | V15.3 Defensive Coding |
| Information disclosure through errors | Exception messages carry an `[ED_81xx]` code and name classes, methods, listeners, service ids and configuration paths, with control characters escaped by kariricode/exception; they never carry event data or configuration values; container failures keep the container's exception in `getPrevious()` instead of copying its message | Listener exceptions propagate unchanged (PSR-14); `getPrevious()` keeps third-party messages | V16.5 Error Handling |
| Data in logs and traces | `LoggingMiddleware` logs the event class, the listener name and timings, never the event; `ObservabilityBridge` labels spans and metrics with the event class and the listener name only | On failure both record the listener exception's message (`error` log field, span status description): keep secrets out of exception messages | V14 Data Protection, V16 Security Logging and Error Handling |
| Incompatible collaborator behind a bridge | Circuit, limiter and processor bridges are typed on kariricode/contract (ADR-011); the duck-typed `ObservabilityBridge` checks its collaborators when constructed (ED_8153) and the span it receives (ED_8154) | A collaborator that implements a port incorrectly is outside this package's control | V15.2 Security Architecture and Dependencies |

## ASVS 5.0

Level 2 is the target. The controls above map to these requirements, each
with a test:

| Control | Test |
|---|---|
| Malformed configuration fails fast with the offending path | `ConfiguratorBridgeTest::testMalformedConfigurationFailsFastWithPath` |
| Unknown classes, non-subscribers and unknown methods are rejected at registration | `ConfiguratorBridgeTest::testUnknownListenerClassFailsFastWithoutContainer`, `::testNonSubscriberClassFailsFast`, `::testUnknownMethodWithoutContainerFailsFast`, `ClassDiscoveryBridgeTest` |
| Only trailing-`*` wildcard patterns are accepted | `WildcardProviderTest::testRejectsInvalidPatterns` |
| The same event instance reaches every listener; a stopped event reaches no further listener | `Psr14ConformanceTest::testDispatchReturnsSameInstanceWithListeners`, `::testStoppableEventIsRespected` |
| A pipeline cannot replace the event | `ProcessorPipelineBridgeTest::testPipelineReturningDifferentEventIsRejected` |
| Rate-limit keys of distinct listeners never collide | `RateLimiterBridgeTest::testDistinctListenersNeverShareABucket` |
| Timing data stays within its capacity | `TimingMiddlewareTest::testCapacityKeepsMostRecentMeasurementsInOrder` |
| Every exception carries its code and belongs to one contract family | `ArfaConformanceTest`, `ExceptionTest` |
| No secrets committed | `tools/secret-scan.php` and its self-test |

## Supply Chain

- Runtime dependencies are interfaces and exception bases only:
  `psr/event-dispatcher`, `kariricode/contract` and `kariricode/exception`,
  which builds on the contract alone. `psr/container` and `psr/log` are
  suggestions, needed only by the classes that use them.
- `composer.lock` is committed, resolved from Packagist with a clean Composer
  home, with no path repository.
- `composer security` validates the manifest and the lock, audits both the
  runtime lock and the toolchain lock (`.kcode/composer.lock`) for advisories,
  and scans the tree for secrets.
- `composer sbom` writes a CycloneDX 1.5 document; CI keeps it as a build
  artifact.
- The toolchain is pinned in `devkit.php`; CI installs kcode with a verified
  checksum, pins every action by its full commit SHA and runs the dependency
  review on pull requests.
- Release tags are created by the maintainer (Spec V4.3.3 §32).

## Hardening checklist for applications

- Load listener configuration only from files the deployment controls.
- Flush or discard each `DeferredDispatcher` at the end of its unit of work.
- Pass `sleep:` to `RetryMiddleware` under an event loop or Swoole.
- Keep secrets and personal data out of exception messages raised by listeners.
- Put `RateLimiterBridge` and `CircuitBreakerBridge` on listeners that call
  external systems.

## References

- OWASP ASVS 5.0: https://owasp.org/www-project-application-security-verification-standard/
- PSR-14, Event Dispatcher: https://www.php-fig.org/psr/psr-14/
- CycloneDX 1.5: https://cyclonedx.org/docs/1.5/json/
