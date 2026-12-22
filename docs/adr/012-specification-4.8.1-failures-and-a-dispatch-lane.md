# ADR-012: Specification 4.8.1: One Rule per Named Constructor, Typed Failure Data, a Dispatch Lane

## Status

Accepted — V5.1.0 · Amends ADR-010 (codes, families and messages stay as it set them)

## Date

2026-12-17

## Context

KaririCode Specification 4.8.1 gives a failure class its shape (§8.4,
E-073, E-074): one named constructor per rule, none taking a part of its
text from its caller; what a handler needs in typed properties; a private
constructor; and the exception built at the line that finds the fault. An
inline override of an analyser names the tool limitation beside it (E-077),
and a component on the request path declares instruction lanes that read
every result they produce (§13.4, E-078, E-094).

5.0.0 had private constructors and one code per named constructor (ADR-010),
but four named constructors took a text that the caller wrote:
`ProviderException::invalidConfiguration($path, $expectation)`, which
`ConfiguratorBridge` called for five different entries;
`MiddlewareException::invalidArgument($middleware, $argument, $constraint)`,
called with `'>= 1'`, `'>= 0'` and `'>= 1.0'`;
`MiddlewareException::incompatibleCollaborator($bridge, $role, $expected)`,
called for a tracer, a metrics collector and a circuit; and
`UnexpectedResultException::unexpectedResult($bridge, $expected)`. No
exception carried typed data: a handler had to parse the message. Of ten
inline overrides, nine gave a reason without the tool limitation and one
changed nothing. Dispatching, which an application does on the requests it
serves, had no lane.

## Decision

1. **One rule per named constructor.** `ProviderException` gains
   `listenersNotAnArray()`, `subscribersNotAList()`, `bindingsNotAList()`,
   `bindingMalformed()` and `subscriberNotAClassName()`;
   `MiddlewareException` gains `argumentBelowMinimum($middleware,
   $argument, $minimum)`, which takes the minimum as a number, and
   `tracerWithoutStartSpan()`, `metricsWithoutIncrementAndHistogram()` and
   `notACircuitBreaker()`; `UnexpectedResultException` gains
   `spanWithoutEnd()`. Every call site uses them. The four that take a text
   are deprecated until 6.0.0 and keep their 5.0.0 behaviour. Codes and
   messages stay as they were.
2. **Typed failure data**, `public private(set)`, set by the named
   constructor after `new self`: `InvalidListenerException::$listenerType`,
   `$className`, `$method`, `$eventName`;
   `ListenerResolutionException::$serviceId`;
   `ProviderException::$providerClass`, `$path`;
   `MiddlewareException::$middleware`, `$argument`, `$minimum`, `$role`;
   `IntegrationException::$listener`, `$retryAfter`;
   `UnexpectedResultException::$eventClass`, `$returnedType`, `$bridge`.
   Messages name classes, methods, listeners, service ids and configuration
   paths, never event data or configuration values (E-047).
3. **Inline overrides.** Removing all ten was tried: without the `@var
   mixed` of `InstanceResolver` nothing changes, so it goes; each of the
   other nine still hides a Psalm error and names the limitation: Psalm
   reports `MixedAssignment` for any mixed value, even one narrowed on the
   next line, and narrows `callable` where PHPStan does not.
4. **A dispatch lane.** `event-dispatcher-dispatch` dispatches 1,000 plain
   events per pass to three listeners of different priorities through
   `ListenerProvider`, reads how many listeners handled each event, disables
   the cycle collector and fails when the total differs from the expected
   one. The event is not an `Event`, whose metadata reads the clock.
   Instructions per steady pass on PHP 8.4.28,
   `tools/quality/devkit-instructions.json`:

   | Mode | 5.1.0 (baseline) | 5.0.0, same lane |
   |---|---|---|
   | opcache | 16,395,092 | 16,395,092 |
   | jit | 13,580,424 | 13,580,424 |

   The runs set `opcache.file_update_protection=0` through
   `PHP_INI_SCAN_DIR`: with its default of 2 seconds, Devkit 1.9.0 can count
   about 240,000 more instructions in the first lane of a run.
5. **What waits for 6.0.0.** A class for each failure (`ExceptionShapeTest`
   lists the five classes with several codes), the removal of the
   deprecated named constructors and, since 5.2.0, the refusal of a repeated
   binding by `ConfiguratorBridge` without asking for it: 5.x accepted one, so
   §32.3 keeps it accepted, and `refuseRepeats: true` opts in.

## Consequences

- A handler reads the path, the argument and its minimum, the role or the
  listener from typed properties; messages are not part of the
  compatibility promise (§32.3).
- A 5.0 caller of the four deprecated named constructors keeps working
  until 6.0.0.
- `composer perf-cachegrind` gates the cost of a dispatch, where Valgrind is
  installed. `ListenerProvider` sorts the listeners of an event on every
  dispatch; `CachedProvider` keeps the sorted list, and the lane measures the
  provider the README starts with.

## Alternatives Considered

1. **One named constructor that takes a rule from an enum** — rejected: one
   constructor would state many rules, and §8.4 asks for one rule each.
2. **A class for each failure now** — rejected: a `catch` of
   `ProviderException` or `MiddlewareException` would no longer see them,
   which breaks callers inside 5.x (§32.3).
3. **A lane through `CachedProvider`** — rejected for now: the README
   composes it only with wildcards; the lane measures the default.

## References

- KaririCode Specification 4.8.1 §8.4, §13.3, §13.4, §29.2, §32.3; errata E-047, E-073, E-074, E-077, E-078, E-094
- kariricode/exception SPEC-001 §2.3 and §4; its ADR-006
- ADR-005, ADR-009, ADR-010, ADR-011
