# ADR-009: Quality Gates through KaririCode Devkit, with the Root Configs

## Status

Accepted; amended 2026-12-02 (KaririCode Devkit 1.3.1) — V4.1.0

## Date

2026-11-28

## Context

The 4.1.0 review ran PHP-CS-Fixer (PSR-12), PHPStan (level max with the
strict rules, on `src`) and PHPUnit from `require-dev`, ignored
`composer.lock`, and left mutation testing to a PHAR installed by hand. It
had no Psalm, no complexity gate, no secret scan and no CI workflow.

KaririCode Specification V4.3.3 §29.1 names eight gates: tests, the
conformance suite, PHPStan at level max, Psalm at error level 1, PER Coding
Style, the §13 complexity budgets (cyclomatic ≤ 10, cognitive ≤ 15,
nesting ≤ 3, parameters ≤ 4), mutation testing with MSI ≥ 80, and
security. Since the review, the ecosystem moved its toolchain to KaririCode
Devkit: kcode 1.2.x installs the versions pinned in `devkit.php` into
`.kcode/`, with a lock of its own, and runs the configs a component commits
when `devkit.php` sets `'root_configs' => true`. kariricode/router,
exception, circuit-breaker, authenticator, template and the transport
packages run their gates this way and share `tools/complexity.php`,
`tools/sbom.php` and the secret scan.

### Prior Art

- KaririCode Devkit 1.2.2 (`kcode init`, `kcode test`, `kcode run`).
- kariricode/authenticator ADR-011 and kariricode/template ADR-010: the
  same move, with the strict rules kept in the first.

## Decision

| Item | Before | Now |
|---|---|---|
| Tools | `require-dev`: PHP-CS-Fixer, PHPStan with the strict and PHPUnit extensions, PHPUnit | `devkit.php`: PHPUnit 11.5.56, PHPStan 2.3.7 with phpstan-strict-rules 2.1.2 and tomasvotruba/cognitive-complexity 1.2.0, Psalm 6.19.1, PHP-CS-Fixer 3.95.27, Infection 0.35.5 |
| `require-dev` | the tools, `psr/container`, `psr/log` | `psr/container` and `psr/log` only: the tests of ContainerProvider, LazyListener and LoggingMiddleware need them |
| `composer.lock` | ignored | committed, resolved from Packagist with a clean Composer home; `export-ignore` |
| Style | PSR-12 with sorted, used imports | PER Coding Style 3.0 (`@PER-CS3.0`), the version php-cs-fixer implements of the 3.1 the Spec pins (E-046) |
| PHPStan | level max and the strict rules on `src` | the same, plus the cognitive rule; the shared tools stay out, because the strict rules flag two idioms in them, which the components without those rules analyse at level max |
| Psalm | none | error level 1 on `src`, no baseline; `PropertyNotSetInConstructor` suppressed by name for the two virtual properties of TimingMiddleware, which Psalm 6.19 does not model |
| Complexity | none | `kcode complexity` over `src`, empty baseline |
| Mutation testing | covered MSI ≥ 95, run by hand | `composer mutation` through kcode, every thread: MSI ≥ 80 (the Spec) and covered MSI ≥ 95 (this package's target, kept) |
| `composer security` | none | `composer validate --strict`, the audit of the runtime lock and of `.kcode/composer.lock`, the secret scan and its self-test |
| CI | none | the gates on PHP 8.4 with pcov, kcode pinned by version and SHA-256; the suites on PHP 8.5 with the lowest versions the constraints allow; dependency review on pull requests |
| `extra` | `arfa` | `kariricode`: `arfa` 1.3 level 1, `asvs` 5.0 level 2, `spec` 4.3.3, `error-code-range` ED 8100–8199; `branch-alias` `4.x-dev` |

The first measurement found three breaches of §13 and 33 Psalm errors. The
same commit fixes them without changing behaviour:

- `RetryMiddleware` takes its three collaborators as promoted properties and
  falls back to `usleep()`, `mt_rand()` and "retry every throwable" when they
  are null, so the class is a readonly parameter object; `ClassDiscoveryBridge`
  and `ConfiguratorBridge` move each kind of binding into a method of its own.
- Durations convert `hrtime()` to float before dividing; class parents and
  interfaces of an object are read with the `false` case handled; classes
  are instantiated through reflection; listeners from a PSR-14 provider
  (`iterable[callable]`) and services from a PSR-11 container are declared
  `mixed` where they arrive, since both are checked before use; the fiber
  generics are tags that only PHPStan reads.
- `ListenerNameResolver::resolve()` matches the three forms of a callable.
  PHPStan does not narrow `callable` and needs the explicit arms, Psalm does
  and calls the last one unreachable: the one `@psalm-suppress` in `src`.

Amended 2026-12-02: the complexity check, the secret scan and the SBOM
run from KaririCode Devkit 1.3.1 (`kcode complexity`, `kcode secret:scan`,
`kcode sbom`), which ships them since 1.3.0. The copies in `tools/` are
gone, `tools/complexity-baseline.json` lists the accepted breaches, CI
pins kcode 1.3.1 by version and SHA-256, and the tool versions pinned in
`devkit.php` do not change.

## Consequences

### Positive

- The same gates, with the same commands and versions, as the other
  components; both locks are audited.
- Complexity, Psalm and mutation are measured on every push.

### Negative

- `composer install` alone does not bring the tools; contributors install
  kcode once (CONTRIBUTING.md).

## Alternatives Considered

| Alternative | Why not |
|---|---|
| Keep the tools in `require-dev` | their dependencies enter the component's lock and audit surface, and versions drift between components |
| Accept the three §13 breaches in the baseline | the budgets would stop meaning anything; the fixes are small |
| A Psalm baseline | it would hide the next finding of the same kind |
| Drop the strict rules to analyse the shared tools | they caught real defects in the review; the tools are analysed where they are maintained |

## References

- KaririCode Specification V4.3.3 §13, §19, §24, §25, §29, §31, §32; errata E-045, E-046.
- KaririCode Devkit 1.3.1: https://github.com/KaririCode-PHP/devkit/releases/tag/v1.3.1
- kariricode/authenticator ADR-011, kariricode/template ADR-010.
