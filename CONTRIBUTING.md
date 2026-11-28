# Contributing to KaririCode EventDispatcher

Part of the KaririCode Framework. Contributions follow **ARFA 1.3 (Level 1)**
and the **KaririCode Specification V4.3.3**. A pull request is mergeable only
when `composer check` passes.

## Requirements

- PHP 8.4+ and Composer 2
- [KaririCode Devkit](https://github.com/KaririCode-PHP/devkit) (`kcode`)
  1.2.2, checked against its published SHA-256; pcov or Xdebug for mutation
  testing

```bash
git clone https://github.com/KaririCode-PHP/event-dispatcher.git
cd event-dispatcher
composer install     # the runtime and psr/container, psr/log for the tests, from composer.lock
kcode init           # the toolchain pinned in devkit.php, into .kcode/ (ADR-009)
composer check       # cs-check, phpstan, psalm, complexity, the three suites, mutation
composer security    # validate, audit of both locks, secret scan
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
| Security | `composer security` | valid manifest and lock, no advisories in either lock, no secrets |
| SBOM | `composer sbom` | CycloneDX 1.5 written to `sbom.cdx.json` |

A surviving mutant is either killed with a test or documented as equivalent
in SPEC-001.

## Code Standards

The package follows ARFA 1.3 and the KaririCode Code Quality Specification V4.0:

1. `declare(strict_types=1)` in every file; one class, interface or enum per
   file — test fixtures included (`tests/Fixtures/<Name>.php`).
2. Concrete classes are `final`; value objects and stateless services are
   `readonly`. Only the exception base and the abstract event bases are
   extendable.
3. No `toArray()`/`fromArray()`/`jsonSerialize()`, no `get*()` getters (use
   `public readonly` properties or property hooks), no generic
   `\RuntimeException`/`\InvalidArgumentException`: throw the package's
   exceptions through semantic factories with a numeric code.
4. Fail fast: invalid configuration is rejected when it is registered or
   constructed, never skipped silently.
5. PSR-14 rules are not negotiable in `EventDispatcher`: synchronous provider
   order, same event instance, propagation check before each listener,
   original throwable propagates. Classes that cannot honour them must not
   implement `EventDispatcherInterface`.
6. Ecosystem integrations are duck-typed bridges in `Integration/`; never
   re-implement a sibling package's capability here.

### Documentation

- Each source file's class docblock states its domain role and includes an
  ARFA 1.3 principle, its Spec V4.0 classification, an `@see` URL, `@package`,
  `@author`, `@license` and `@since`.
- No tautological docs ("Gets the…", "Executes the…", "Represents a…") and no
  `{@inheritDoc}`.
- Section markers are exactly 72 characters:
  `// ── Name ───…───`.

### Testing

- Every behaviour change comes with a test; every bug fix with a regression
  test that fails on the previous code.
- Unit tests isolate one class; integration tests cover collaborations and
  bridges; the conformance suite covers PSR-14.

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

This package owns 8100–8199:

| Range | Use |
|---|---|
| 8100–8109 | Dispatcher (reserved) |
| 8110–8119 | `InvalidListenerException` |
| 8120–8129 | `ProviderException` |
| 8130–8139 | `MiddlewareException` |
| 8140–8149 | Deferred/async (reserved) |
| 8150–8159 | `IntegrationException` |

Retired codes (8100, 8101, 8111–8113, 8120) must not be reused.
`ExceptionTest` enforces uniqueness, the range and the retired list.

Ecosystem allocation:

| Range | Package |
|---|---|
| 1000–1499 | AsyncPrimitives |
| 2000–2499 | EventLoop |
| 3000–3049 | Async |
| 4000–4099 | Queue |
| 7100–7199 | CircuitBreaker |
| 8100–8199 | EventDispatcher |
| 8200–8249 | Observability |
| 8300–8399 | RateLimiter |
