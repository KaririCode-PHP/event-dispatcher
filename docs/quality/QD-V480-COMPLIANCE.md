# QD-V480-COMPLIANCE: kariricode/event-dispatcher

Quality record against KaririCode Specification 4.8.1 (§29.4), written from
measured runs: the CI run of pull request #12 at `f6c7c026e79bfdbbcb52107b86af6342bb7b592b`
(2026-12-22), [run 51062254144](https://github.com/KaririCode-PHP/event-dispatcher/actions/runs/51062254144), on PHP 8.4.29 with
KaririCode Devkit 1.9.0 (`kcode.phar`, SHA-256
`a60e91f4e53086d371afae19967cfca9de83092665de304c2cfe7f8d24176d4b`) and the
tools locked in `devkit.lock`. The component version is 5.2.0; it is released with that code, and only documentation changed after the run.

**Status: PASS** — every §29.1 check that applies ran and passed.

**Standards:** Specification 4.8.1; ARFA 1.3 level 1; ASVS 5.0 level 2 (`composer.json`, `extra.kariricode`).

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Code style | `composer cs-check` | 0 files to fix, @PER-CS3x0 | Found 0 of 99 files to fix | pass |
| Static analysis | `composer phpstan` | level max, 0 errors, no baseline | no errors | pass |
| Type coverage | `composer psalm` | error level 1, 0 errors, no baseline | no errors | pass |
| Complexity | `composer complexity` | §13 budgets | 147 methods within the §13 budgets of the Specification 4.8.0; 0 accepted breaches | pass |
| Algorithmic cost | `kcode perf:audit` | 0 findings outside the baseline | 44 file(s) in 41 ms, 0 finding(s), 0 accepted by the baseline | pass |
| Instruction counts | `composer perf-cachegrind` | every lane within 1% of the baseline (§13.4) | event-dispatcher-dispatch 17,235,860 (opcache) and 14,279,021 (jit) instructions per steady pass, −0.01% and 0.00% of v5.1.1. Both revisions were measured on one build of PHP 8.4.28, on which v5.1.1 itself counts 5.1% above the committed baseline, written on another build (local run; ADR-012) | pass |
| Unit tests | `composer test` | every suite passes; failOn* set | 351 tests, 3119 assertions | pass |
| Mutation | `composer mutation` | MSI ≥ 80%, covered MSI ≥ 95% (ADR-009) | covered-code MSI 95%, mutation code coverage 100%, 30 escaped | pass |
| Security | `composer security` | no advisory; secret scan clean | no advisory, secret-scan: 0 finding(s) | pass |
| Specification | `kcode spec:check` | 0 failed | passed (7 passed, 1 warning(s), 0 failed, 0 incomplete) | pass |
| Examples (§17.3) | `kcode docs:examples:run` | 0 failed | 19 examples: 4 passed, 0 failed, 15 illustrative not run. | pass |

PHPStan and Psalm run without a baseline, and the `perf:audit` baseline is empty. `psalm.xml` declares issue handlers (see the file). `kcode perf:audit` of Devkit 1.9.0 found one KC-PERF-007 in `DeferredDispatcher::flush()`, a spread that ran once before a throw: the events that wait for the next flush are now put back after the loop.

The warning of `kcode spec:check` says that kcode 1.9.0 checks against the
4.8.0 manifest it bundles while the component declares 4.8.1, a patch that
changes no rule (E-093). The PER-CS rule set takes its canonical name,
`@PER-CS3x0`, which clears the second warning of the run.

## Reproduction

CI repeats every row above but the instruction counts on each push to `main`
and on each pull request. CI does not install Valgrind: `composer
perf-cachegrind` runs where it is installed, against the baseline in
`tools/quality/devkit-instructions.json` (PHP 8.4.28, OPcache with and
without the JIT; ADR-012).

## Not automated

Open, not scored (E-006):

- G2: the content criteria C1–C5 of the documentation, beyond the examples
  that run.
- G3: a manual review for P0 issues.
- The coverage floors of §19.5: CI does not publish a coverage report.

## Open items

| Item | Owner |
|---|---|
| Signed tag for the release (§32.2) | author |
