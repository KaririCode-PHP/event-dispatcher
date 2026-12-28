# Security Policy — kariricode/event-dispatcher

Part of the KaririCode Framework. Security baseline: OWASP ASVS 5.0, target
level 2 (`extra.kariricode.asvs` in `composer.json`), KaririCode
Specification V4.11.0 §20–§24 and §32.

## Policy boundaries

This policy covers official KaririCode releases and this repository's
published material. An upstream flaw is in scope even if first found in a
downstream application. Use synthetic data in reports; do not send credentials,
customer data, or production dumps.

Application teams review their integrations and operate their own deployments.
This policy does not offer incident response for third-party systems, a fixed
service level, or any additional warranty. It does not change the applicable
license, separate written agreements, or rights and obligations under
applicable law. This policy is not permission to test any system.

## Reporting a vulnerability

E-mail [security@kariricode.org](mailto:security@kariricode.org) with a description, the affected
version and a minimal reproduction. Do not open a public issue for
vulnerabilities.

## Risk-based remediation targets

For supported releases, a confirmed vulnerability in this package, in a runtime
dependency or in the tools that build a release is corrected within these
calendar days, counted from the day its severity is confirmed (ASVS 5.0 V15.1.1):

| Priority | Remediation target |
|---|---|
| Critical or actively exploited | Immediate triage; within 7 days |
| High | Within 30 days |
| Medium | Within 90 days |
| Low | Within 180 days |

They are targets, not guarantees. Specification §24.6 applies as well: a report is
acknowledged within 7 days and triaged within 14, in private, and disclosure is
coordinated. A stricter deadline of another policy comes first. An exception
records its reason, the mitigation, an owner and an expiry date.

## Supported Versions

| Version | Status |
|---|---|
| 5.x | Supported |
| < 5.0 | Not supported |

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
| Configuration that names arbitrary classes | `ConfiguratorBridge` and `ClassDiscoveryBridge` build only classes that exist, through the container or a no-argument constructor; subscribers must implement `EventSubscriber`, methods must be public and callable; a malformed entry fails at boot with its path (ED_8124), and a class or a method that is not there fails too (ED_8114–8117, ED_8121): at boot, or on the first dispatch for a listener of `ConfiguratorBridge` that a container builds; none is skipped | Whoever writes the listener configuration chooses which autoloadable classes are built and their constructors run: treat it as code, never build it from request data | V13 Configuration, V15.3 Defensive Coding |
| Pattern injection in wildcard listeners | `WildcardProvider` accepts only `prefix*` (one trailing `*`, ED_8122) and matches with `str_starts_with()`; no regular expression is built from a pattern | A broad prefix (`App\*`) subscribes a listener to every event under it, by design | V15.3 Defensive Coding |
| Event substitution or loss between listeners | Every listener receives the same instance (PSR-14, `Psr14ConformanceTest`); `ProcessorPipelineBridge` refuses a replaced event (ED_8152); `DeferredDispatcher::flush()` re-queues the remainder after a failure | Listeners can still change mutable events in place; `StoppableEvent` is the only mutable base class (ADR-007) | V15.3 Defensive Coding |
| One listener exhausting another's quota or circuit | Each listener has a stable identity (ADR-008); rate-limit keys are `rawurlencode()`d, so `A\B::c` and `A_B::c` no longer share a bucket; circuits are resolved per listener name | Closures defined on the same line share an identity; name them through `NamedListener` when that matters | V2.4 Anti-automation |
| Resource exhaustion in long-running workers | `TimingMiddleware` keeps a fixed-size ring buffer (`capacity`); `RetryMiddleware` validates its options (ED_8130) and accepts a non-blocking `sleep`; `CachedProvider` memoises per event class | `DeferredDispatcher` buffers without a bound: flush or discard it per unit of work; the default retry wait is a blocking `usleep()` | V15.3 Defensive Coding |
| Information disclosure through errors | Exception messages carry an `[ED_81xx]` code and name classes, methods, listeners, service ids and configuration paths, with control characters escaped by kariricode/exception; they never carry event data or configuration values; container failures keep the container's exception in `getPrevious()` instead of copying its message | Listener exceptions propagate unchanged (PSR-14); `getPrevious()` keeps third-party messages | V16.5 Error Handling |
| Data in logs and traces | `LoggingMiddleware` logs the event class, the listener name and timings, never the event; `ObservabilityBridge` labels spans and metrics with the event class and the listener name only | On failure both record the listener exception's message (`error` log field, span status description): keep secrets out of exception messages | V14 Data Protection, V16 Security Logging and Error Handling |
| Incompatible collaborator behind a bridge | Circuit, limiter and processor bridges are typed on kariricode/contract (ADR-011); the duck-typed `ObservabilityBridge` checks the method names of its collaborators when constructed (ED_8153) and the span it receives (ED_8154) | A collaborator that implements a port incorrectly is outside this package's control; `ObservabilityBridge` does not check method parameters, so the tracer and the metrics of kariricode/observability need an adapter, and without one each listener call fails with a `TypeError` | V15.2 Security Architecture and Dependencies |

## ASVS 5.0 requirement map

The target is level 2 (`extra.kariricode.asvs`). ASVS verifies applications, so each
row names what the package does toward a requirement and what stays with the
application; the threat model above gives the reasoning. Requirement texts:
[OWASP ASVS 5.0.0](https://github.com/OWASP/ASVS/tree/v5.0.0).

| Requirement | Level | What the package does | Left to the application | Evidence |
|---|---|---|---|---|
| V1.2.9 regular expressions | 2 | wildcard listeners accept only `prefix*` and match with `str_starts_with()`; no regular expression is built from a pattern | — | `WildcardProviderTest::rejectsInvalidPatterns` |
| V1.3.2 dynamic code | 1 | configuration and discovery build only classes that exist, through the container or a no-argument constructor; subscribers must implement `EventSubscriber` and methods must be public; a malformed entry fails at boot with its path | treat listener configuration as code; never build it from request data | `ConfiguratorBridgeTest::malformedConfigurationFailsFastWithPath`, `unknownListenerClassFailsFastWithoutContainer`, `nonSubscriberClassFailsFast`, `unknownMethodWithoutContainerFailsFast`, `ClassDiscoveryBridgeTest` |
| V2.4.1 anti-automation | 2 | `RateLimiterBridge` limits each listener in its own bucket; keys are `rawurlencode()`d, so distinct listeners never share one | set the limits on listeners that call external systems | `RateLimiterBridgeTest::distinctListenersNeverShareABucket`, `aFailingLimiterStopsTheListener` |
| V15.1.2 SBOM | 2 | `composer.lock` committed; `composer sbom` writes CycloneDX 1.5; `composer security` audits both locks (see Supply Chain) | keep the application's own inventory | CI, `composer sbom` |
| V15.1.3, V15.2.2 resource-demanding functionality | 2 | the threat model names it; `TimingMiddleware` keeps a fixed-size ring buffer; `RetryMiddleware` validates its options and takes a non-blocking `sleep` | flush or discard each `DeferredDispatcher`, which has no bound; pass `sleep:` under an event loop | `TimingMiddlewareTest::capacityKeepsMostRecentMeasurementsInOrder`, `RetryMiddlewareTest::rejectsInvalidOptions` |
| V16.2.5 sensitive data in logs | 2 | `LoggingMiddleware` records the event class, the listener and the duration, never the event; `ObservabilityBridge` labels spans and metrics the same way | keep secrets out of listener exception messages, which failure records carry | `LoggingMiddlewareTest::recordsCarryEventListenerAndDuration`, `failureRecordCarriesErrorDetails`, `aFailureRecordNeverCarriesTheEvent` |
| V16.5.1 generic error messages | 2 | messages carry an `[ED_81xx]` code and name classes, methods, listeners, service ids and configuration paths, never event data or configuration values; container failures stay in `getPrevious()` | answer clients without exception messages | `ExceptionTest`, `ArfaConformanceTest`, `ConfiguratorBridgeTest::aRefusedConfigurationValueStaysOutOfTheMessage` |
| V16.5.2 external resource failures | 2 | `CircuitBreakerBridge` keeps a circuit per listener and skips an open one, silently or with an exception | wrap listeners that call external systems | `CircuitBreakerBridgeTest::resolvesCircuitPerListenerName`, `skipsSilentlyWhenCircuitOpen` |
| V16.5.3 fail securely | 2 | every listener gets the same event instance and a stopped event reaches no further listener; a pipeline that replaces the event is refused; a failed `flush()` re-queues the rest in order | — | `Psr14ConformanceTest::dispatchReturnsSameInstanceWithListeners`, `stoppableEventIsRespected`, `ProcessorPipelineBridgeTest::pipelineReturningDifferentEventIsRejected`, `DeferredDispatcherTest::everyRemainingEventIsRequeuedInOrder` |

No secrets are committed: `kcode secret:scan` and its self-test run in CI.

The tests that inject a fault or hostile input into one of these controls and
expect a refusal form the group `fail-closed` (Specification §24.2): run them
with `kcode test --group=fail-closed`, or with `composer security`.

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
- Release tags are created by the maintainer (Spec V4.11.0 §32).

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
