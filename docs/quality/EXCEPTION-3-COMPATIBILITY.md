# Exception 3 compatibility candidate

The dependency-compatibility increment starts from PR #13 revision
`dad491193ebdebe17235565574267666b5993ae1`. No runtime source, DevKit lock,
benchmarks, thresholds or declared Specification/ARFA/ASVS levels changed.
Composer 2.11.4 refreshed the content hash and lock plugin API metadata;
the committed dependency versions remain unchanged.

## Dependency matrix

Measured with admitted DevKit 1.14.2 (PHAR SHA-256
`e327eee05cedd853e5a043468ea4ba194b322067cb03e8df3648e28e92eba637`)
on PHP 8.4.29:

| Composer resolution | Tests / assertions | PHPStan max | Psalm level 1 |
| --- | ---: | --- | --- |
| Contract 2.16.0 / Exception 2.1.10 (committed lock) | 351 / 3,119 | PASS | PASS |
| Contract 2.17.3 / Exception 3.0.0 (isolated Composer update) | 351 / 3,119 | PASS | PASS |

The alternate installation resolved the published packages at Contract
commit `164b0efea7bbc49ad2a3996403176c5dca50af55` and Exception commit
`23537b11467fea7427a03f821bc7e99fbe394862`, matching their signed release
tag targets. The original lock was restored and its packages reinstalled.
Both resolutions ran four executable documentation examples, including
the standalone stoppable event, with no failures.

## Instruction counts

The unchanged DevKit `perf:cachegrind` benchmark and 1% tolerance passed
on the baseline's PHP 8.4.28, using the official docker-library/php
8.4.28-cli-trixie Linux amd64 layer
`sha256:c558b4229e0d1fb50d526c6552e76810c9b42e326f0005be539149a496e6fdd7`
and Valgrind 3.24.0. Both resolutions gave identical counts:

| Lane | Committed baseline | Original lock | Alternate dependencies | Change |
| --- | ---: | ---: | ---: | ---: |
| OPcache | 16,620,092 | 15,953,085 | 15,953,085 | -4.01% |
| JIT | 13,673,422 | 13,212,416 | 13,212,416 | -3.37% |

Both lanes reported zero GC runs. The 8.4.29 diagnostic also gave identical
counts in both resolutions (15,422,083 and 12,808,414); it is not used for
the baseline verdict. No recalibration is proposed.

## Remaining admission work

The compatibility increment does not resolve the existing multi-code
exception classes scheduled for 6.0 in ADR-012. It does not assert new
G1–G6 admission. Current mutation, coverage, full independent security
and maintainer review remain required. Historical quality records remain
unchanged.
