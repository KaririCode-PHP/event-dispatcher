# QD-V433-COMPLIANCE: kariricode/event-dispatcher 4.1.0

- **Status: PASS** (automated gates)
- **Date:** 2026-11-28
- **Component:** kariricode/event-dispatcher 4.1.0; kariricode/contract ^2.11 (2.12.1 locked); kariricode/exception ^2.0.2 (2.0.2 locked); psr/event-dispatcher ^1.0
- **Standards:** KaririCode Spec V4.3.3 §29 (gates) and §32 (supply chain); ARFA 1.3 level 1 (Structural); OWASP ASVS 5.0 level 2; PSR-14
- **Authors:** Walmir Silva <walmir.silva@kariricode.org>

Every automated gate of §29.1 passes, locally and in CI: run
[46104322539](https://github.com/KaririCode-PHP/event-dispatcher/actions/runs/46104322539)
passed the gates on PHP 8.4.28 and the suites on PHP 8.5.13 with the lowest
dependencies, at `0d6d58b`. The status turns FAIL if a gate fails. PASS
covers the automated gates (G1, G4, G5, G6); G3 needs a second reviewer
(§8). No score is assigned (E-006).

Toolchain amended 2026-12-02: the complexity check, the secret scan and
the SBOM run from KaririCode Devkit 1.3.1 (`kcode complexity`,
`kcode secret:scan` with its self-test, `kcode sbom`), and CI pins kcode
1.3.1 by version and SHA-256. The copies in `tools/` are gone; the tool
versions pinned in `devkit.php` do not change.

## 1. Gates (Spec V4.3.3 §29.1)

Measured locally on 2026-11-28 (§2). CI reported the same tests and the
same mutants (688: 660 killed, 6 timed out, 22 escaped).

| Gate | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Tests | `composer test` | all pass, no warning, notice, deprecation or risky test | 298 tests: unit 193, integration 66, conformance 39 | pass |
| Conformance | `composer test-conformance` | all pass | 39 tests: `ArfaConformanceTest` (20 rules, §3), `CodeBlockRegistryTest` 3, `Psr14ConformanceTest` 16 | pass |
| PHPStan | `composer phpstan` | level max on `src`, strict rules, cognitive complexity ≤ 15 | 0 errors | pass |
| Psalm | `composer psalm` | level 1 on `src`, no baseline | 0 errors; 98.6535 % of types inferred | pass |
| Coding standard | `composer cs-check` | PER-CS (E-045, E-046) | 0 of 95 files to fix | pass |
| Complexity | `composer complexity`, `composer phpstan` | cyclomatic ≤ 10, nesting ≤ 3, parameters ≤ 4 per method of `src`; cognitive ≤ 15 (§13) | 131 methods within the budgets; empty baseline | pass |
| Mutation | `composer mutation` | MSI ≥ 80 (§19.4); covered-code MSI ≥ 95 (this package, ADR-009) | 688 mutants: 660 killed, 6 timed out, 22 escaped; MSI 96.80 %, covered-code MSI 96.80 %; mutation code coverage 100 % (§7) | pass |
| Security | `composer security` | valid manifest and lock, no advisory, no secret | manifest and lock valid; no advisories in the runtime lock or in `.kcode/composer.lock`; secret scan 0 findings (self-test ok) | pass |

Coverage with PCOV, suites `unit` and `integration`: lines 100 % (593/593),
methods 100 % (125/125), classes and enums 100 % (38/38). Most tests declare
no `#[CoversClass]`, so PHPUnit and Infection count every line a test runs.

The suites also pass against the lowest versions the constraints allow, in
CI on PHP 8.5.13: kariricode/contract 2.11.0, kariricode/exception 2.0.2,
psr/event-dispatcher 1.0.0, psr/container 2.0.0 and psr/log 3.0.0.

`composer sbom` wrote a CycloneDX 1.5 document with 3 runtime components
(kariricode/contract 2.12.1, kariricode/exception 2.0.2,
psr/event-dispatcher 1.0.0) and the development components marked
`excluded` (115 in CI).

## 2. Environment and Metadata

| Item | Value |
|---|---|
| Runtime | PHP 8.4.28 CLI, PCOV |
| Toolchain | KaririCode Devkit 1.2.2 with the root configs (ADR-009): PHPUnit 11.5.56, PHPStan 2.3.7 with phpstan-strict-rules 2.1.2, Psalm 6.19.1, PHP-CS-Fixer 3.95.27, Infection 0.35.5, tomasvotruba/cognitive-complexity 1.2.0 |
| Lock | `composer.lock` with the runtime and `psr/container`, `psr/log` for the tests, resolved from Packagist with a clean Composer home; no path repository |
| `extra.kariricode` (gate G4, errata E-044) | `arfa` 1.3 level 1, `asvs` 5.0 level 2, `spec` 4.3.3, `error-code-range` ED 8100–8199 |
| Error codes | `EdCode`, 15 codes in 8110–8154, prefix ED; CODE-BLOCKS.md of kariricode/exception lists the block as claimed |

## 3. Conformance Rules (§29.2)

`tests/Conformance/ArfaConformanceTest.php`; all 20 pass.

| Rule | Reference |
|---|---|
| Every source file is strict and declares exactly one named type | §25, PSR-4 |
| Docblocks meet the five comment criteria (C1 summary; Preconditions, Thread-safety, Side effects, Example, References) | §17 |
| Section markers are 72 columns wide | §25 |
| Concrete classes are final | §5 |
| Value objects, events and configuration are final readonly | §5.2 |
| Readonly classes declare no property hooks | E-040 |
| Class constants are typed | §25 |
| Inheritance inside the package is at most two levels deep | §18 |
| No type keeps mutable static state | §5 |
| Names and methods avoid the forbidden patterns (Interface suffix, Manager/Helper/Util, toArray/fromArray/jsonSerialize, zero-argument get*) | §18, E-001 |
| Regular expressions anchor the end with `\z` | §24 |
| Call sites with three or more arguments name them (printf family and the duck-typed observability collaborators exempt) | §30 |
| Error codes are unique and inside the reserved block | §8 |
| Exceptions are built only by their named constructors | §8 |
| Every concrete exception belongs to exactly one contract family | §8.4 |
| `composer.json` declares the ARFA, ASVS and Spec versions | §29.3 G4, E-044 |
| `composer.json` exposes the eight quality gates | §29.1 |
| Supply chain is pinned: CI actions by commit SHA, toolchain in `devkit.php` | §32 |
| Documentation follows the canonical layout: 11 ADRs with the seven sections, this record, SECURITY.md sections, CHANGELOG headings | §17, §31 |
| Documentation and sources cite Spec V4.3.3 | §17 C5 |

`CodeBlockRegistryTest` checks that `EdCode` is a valid code table, that
CODE-BLOCKS.md of kariricode/exception gives this package its block and
prefix, and the documented sub-ranges. `Psr14ConformanceTest` checks the
dispatcher rules of PSR-14 and runs the parent-type rule against every
provider.

## 4. Error Model (§8)

Every exception implements `EventDispatcherException` and extends the
kariricode/exception base of exactly one kariricode/contract family
(ADR-010): Configuration (`InvalidListenerException`, `ProviderException`,
`MiddlewareException`), ContainerFailure (`ListenerResolutionException`),
Runtime (`IntegrationException`) and Protocol
(`UnexpectedResultException`). `$errorCode` is an `EdCode` case and
`getCode()` its integer; messages start with `[ED_<code>]` and name
classes, methods, listeners, service ids or configuration paths, never
event data, configuration values or a container's message (kept in
`getPrevious()`). Listener throwables propagate unwrapped, as PSR-14
requires.

## 5. Security Controls (ASVS 5.0, level 2 declared)

| Control | Test |
|---------|------|
| Malformed listener configuration fails at boot with its path | `ConfiguratorBridgeTest::testMalformedConfigurationFailsFastWithPath` |
| Unknown classes, non-subscribers and unknown methods are rejected at registration | `ConfiguratorBridgeTest`, `ClassDiscoveryBridgeTest` |
| Wildcards accept only `prefix*`; no pattern becomes a regular expression | `WildcardProviderTest::testRejectsInvalidPatterns` |
| The same event instance reaches every listener; a pipeline cannot replace it | `Psr14ConformanceTest`, `ProcessorPipelineBridgeTest::testPipelineReturningDifferentEventIsRejected` |
| Rate-limit keys of distinct listeners never collide | `RateLimiterBridgeTest::testDistinctListenersNeverShareABucket` |
| Timing data is bounded in long-running workers | `TimingMiddlewareTest::testCapacityKeepsMostRecentMeasurementsInOrder` |
| Container failures do not leak the container's message | `ExceptionTest::testResolutionFailedKeepsTheContainerErrorAsPrevious` |
| No secrets committed | `kcode secret:scan` and its self-test |

SECURITY.md keeps the threat model, the residual risks and the supply-chain
controls.

## 6. Judgment Calls

| Topic | Decision | Reason |
|-------|----------|--------|
| Runtime dependencies | `psr/event-dispatcher`, kariricode/contract, kariricode/exception | interfaces and exception bases; kariricode/exception builds on the contract alone (§31) |
| Bridges | circuit, limiter and processor typed on kariricode/contract; `ObservabilityBridge` duck-typed | the contract has no tracing or metrics port yet (ADR-011) |
| Covered MSI ≥ 95 | stricter than the §19.4 floor of 80 | the package kept 95 since the 4.1.0 review (ADR-009) |
| PHPStan scope | `src` only, with strict rules | the shared tools in `tools/` are not package code (ADR-009) |
| PER-CS 3.1 | checked with `@PER-CS3.0` | PHP-CS-Fixer 3.95 implements 3.0 (E-046) |
| Psalm | `PropertyNotSetInConstructor` suppressed for `TimingMiddleware::$measurements` and `$totalDurationMs`; one `TypeDoesNotContainType` in `ListenerNameResolver` | Psalm 6.19 does not model get-only hooked properties, and it disagrees with PHPStan on narrowing a callable |
| Codes 8100, 8101, 8111–8113, 8120 | retired, never reused | declared in 4.0.x and never thrown |

## 7. Mutation Testing

| Measure | 2026-09-30 (review) | 2026-11-28 |
|---------|-------|-------|
| Mutants | 667 | 688 |
| Detected (killed, timed out, errored) | 648 | 666 |
| Escaped | 19 | 22 |
| Covered-code MSI | 97 % | **96.80 %** (gate: 95 %) |

The 6 time-outs are mutants that make a loop endless, three in the fiber
scheduling loop of `AsyncDispatcher` and three in the retry loop of
`RetryMiddleware`; Infection counts them as detected. The 22 escaped
mutants are equivalent or precision-only, listed in SPEC-001 §13: rounding
of logged durations (8), jitter and back-off arithmetic of
`RetryMiddleware` (7), array keys and sequence numbers that are never
observable (3), the `WeakMap` flag of `ProcessorPipelineBridge`, the
unreachable default arm of `ListenerNameResolver`, and two `return`
statements whose removal leaves the same state.

## 8. Open Items

| # | Item | Closes when |
|---|---|---|
| 1 | G3: independent review for P0 findings | a second reviewer signs off |
| 2 | `ObservabilityBridge` duck-typed | kariricode/contract defines tracing and metrics ports (ADR-011) |
| 3 | kariricode/processor-pipeline `Pipeline` needs an adapter | that package declares `Processor\Processor` on `Pipeline` (README §6.11) |
