# Contributing to KaririCode EventDispatcher

Part of the KaririCode Framework. Contributions follow **ARFA 1.3 (Level 1)**
and the **KaririCode Specification** version declared in `composer.json`. A pull
request is mergeable only when `composer check` passes.

## Requirements

- PHP 8.4+ and Composer 2
- [KaririCode Devkit](https://github.com/KaririCode-PHP/devkit) (`kcode`):
  install once the release that `.github/workflows/ci.yml` pins by version and
  SHA-256; pcov or Xdebug for mutation testing

```bash
git clone https://github.com/KaririCode-PHP/event-dispatcher.git
cd event-dispatcher
composer install     # the runtime and psr/container, psr/log for the tests, from composer.lock
kcode init           # the toolchain pinned in devkit.php, into .kcode/ (ADR-009)
composer check       # cs-check, phpstan, psalm, complexity, the three suites, mutation
composer security    # validate, audit of both locks, secret scan, fail-closed tests
```

## Quality Gates

| Gate | Command | Must report |
|---|---|---|
| Tests | `composer test` (`kcode test --testsuite=unit` for one suite) | OK, no warnings, risky tests or deprecations |
| Conformance | `composer test-conformance` | OK |
| PHPStan, level max, strict rules, cognitive complexity ≤ 15 | `composer phpstan` | `[OK] No errors` |
| Psalm, error level 1 | `composer psalm` | `No errors found!` |
| PER Coding Style | `composer cs-check` (`composer cs-fix` to apply) | 0 files to fix |
| Complexity (§13) | `composer complexity` | cyclomatic ≤ 10, nesting ≤ 3, parameters ≤ 4; `tools/complexity-baseline.json` may only shrink |
| Mutation testing | `composer mutation` | MSI ≥ 80 and covered MSI ≥ 95 |
| Security | `composer security` | valid manifest and lock, no advisories in either lock, no secrets, and the `fail-closed` tests pass (`kcode test --group=fail-closed`) |
| SBOM | `composer sbom` | CycloneDX 1.5 written to `sbom.cdx.json` |

A surviving mutant is either killed with a test or documented as equivalent
in SPEC-001.

## Code Standards

The package follows ARFA 1.3 and the KaririCode Specification V4.11.0;
`ArfaConformanceTest` checks the rules below that a tool can check:

1. `declare(strict_types=1)` in every file; one class, interface or enum per
   file — test fixtures included (`tests/Fixture/<Name>.php`).
2. Concrete classes are `final`; value objects and stateless services are
   `readonly`. Only the abstract event bases are extendable;
   `EventDispatcherException` is an interface.
3. No `toArray()`/`fromArray()`/`jsonSerialize()`, no `get*()` getters (use
   `public readonly` properties or property hooks), no generic
   `\RuntimeException`/`\InvalidArgumentException`: throw the package's
   exceptions through their named constructors, each with its `EdCode` case.
   Calls with three or more arguments name them (§30).
4. Fail fast: invalid configuration is rejected when it is registered or
   constructed, never skipped silently.
5. PSR-14 rules are not negotiable in `EventDispatcher`: synchronous provider
   order, same event instance, propagation check before each listener,
   original throwable propagates. Classes that cannot honour them must not
   implement `EventDispatcherInterface`.
6. Ecosystem integrations are bridges in `Integration/`, typed on
   kariricode/contract where it defines the role (ADR-011); never
   re-implement a sibling package's capability here.

### Documentation

- Each type docblock meets the comment criteria of Spec V4.11.0 §17: a
  summary of its domain role (C1), then `Preconditions:`, `Thread-safety:`,
  `Side effects:`, an `Example` and `References:` naming the ARFA 1.3
  principles of level 1 (P1, P4, P5), the Spec V4.11.0 sections and an
  external `@see` (C2–C5). No `@package`, `@author`, `@license` or `@since`
  tags.
- No tautological docs ("Gets the…", "Executes the…", "Represents a…") and no
  `{@inheritDoc}`.
- Section markers are exactly 72 characters:
  `// ── Name ───…───`.

### Testing

- Every behaviour change comes with a test; every bug fix with a regression
  test that fails on the previous code.
- Unit tests isolate one class; integration tests cover collaborations and
  bridges; the conformance suite covers PSR-14 (`Psr14ConformanceTest`), the
  ARFA 1.3 and Spec V4.11.0 rules (`ArfaConformanceTest`) and the code block
  (`CodeBlockRegistryTest`).

## Architecture Decisions

Read `docs/adr/` before structural changes. New decisions get an ADR in this
format:

```markdown
# ADR-NNN: Title

## Status
Proposed | Accepted — V<version> | Superseded by ADR-NNN

## Date
YYYY-MM-DD

## Context
### Prior Art

## Decision

## Consequences
### Positive
### Negative

## Alternatives Considered

## References
```

## Pull Request Process

1. Branch from `main`.
2. Write the failing test first.
3. Implement, then run `composer check`.
4. Add an entry under `[Unreleased]` in `CHANGELOG.md`.
5. Reference the ADRs/SPEC sections your change touches.

## Error Codes

This package owns block 8100–8199 of the ecosystem registry, prefix ED
(CODE-BLOCKS.md of kariricode/exception). Each code is an `EdCode` case;
each exception extends the kariricode/exception base of its family
(ADR-010).

| Code | Factory | Family |
|---|---|---|
| 8110 | `InvalidListenerException::notCallable()` | Configuration |
| 8114 | `InvalidListenerException::invalidMethod()` | Configuration |
| 8115 | `InvalidListenerException::classNotFound()` | Configuration |
| 8116 | `InvalidListenerException::notASubscriber()` | Configuration |
| 8117 | `InvalidListenerException::invalidSubscription()` | Configuration |
| 8121 | `ListenerResolutionException::resolutionFailed()` | ContainerFailure |
| 8122 | `ProviderException::invalidPattern()` | Configuration |
| 8123 | `ProviderException::registrationNotSupported()` | Configuration |
| 8124 | `ProviderException::invalidConfiguration()` | Configuration |
| 8130 | `MiddlewareException::invalidArgument()` | Configuration |
| 8150 | `IntegrationException::circuitOpen()` | Runtime |
| 8151 | `IntegrationException::rateLimitExceeded()` | Runtime |
| 8152 | `UnexpectedResultException::eventSubstituted()` | Protocol |
| 8153 | `MiddlewareException::incompatibleCollaborator()` | Configuration |
| 8154 | `UnexpectedResultException::unexpectedResult()` | Protocol |

Retired codes (8100, 8101, 8111–8113, 8120) are never reused; `ExceptionTest`
and `CodeBlockRegistryTest` enforce the table, the block and the retired
list.
