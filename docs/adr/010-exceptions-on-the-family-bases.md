# ADR-010: Exceptions on the kariricode/exception Bases, Codes in EdCode

## Status

Accepted — V4.1.0

## Date

2026-11-28

## Context

The 4.1.0 review left a non-final `EventDispatcherException extends
\RuntimeException` as the root of four final classes, each holding its
codes as integer constants: `InvalidListenerException` (8110, 8114–8117),
`ProviderException` (8121–8124), `MiddlewareException` (8130) and
`IntegrationException` (8150–8154). Every failure was a
`\RuntimeException`, none implemented a kariricode/contract family, and
several messages repeated the rejected value or the container's own
message.

KaririCode Specification V4.3.3 §8.4 asks every exception to implement
exactly one contract family, and errata E-047 keeps rejected values out of
messages. kariricode/exception 2.0 provides that for every component:
abstract bases for the six families, each extending the matching SPL
exception; the `ErrorCode` interface for a code enum; the `[PREFIX_code]`
message prefix with control characters escaped; and CODE-BLOCKS.md, the
registry of record, which lists 8100–8199 for kariricode/event-dispatcher
under the prefix ED, status claimed.

### Prior Art

- kariricode/template ADR-011, kariricode/dataflow ADR-021 and
  kariricode/observability ADR-021: the same move.

## Decision

- `EdCode`, an int-backed enum implementing `ErrorCode`, holds the fifteen
  codes with their numbers: prefix ED, block 8100–8199. The retired codes
  (8100, 8101, 8111–8113, 8120) stay retired.
- `EventDispatcherException` becomes an interface extending the contract's
  `ExceptionInterface`, so `catch (EventDispatcherException $e)` keeps
  working.
- Each final exception extends the base of its family and implements the
  interface; a class whose codes spanned families is split:

  | Class | Base (family) | Codes |
  |---|---|---|
  | `InvalidListenerException` | ConfigurationException | 8110, 8114–8117 |
  | `ProviderException` | ConfigurationException | 8122–8124 |
  | `ListenerResolutionException` (new) | ContainerException (ContainerFailure) | 8121, was `ProviderException::resolutionFailed()` |
  | `MiddlewareException` | ConfigurationException | 8130; 8153, was `IntegrationException::incompatibleCollaborator()` |
  | `IntegrationException` | RuntimeException | 8150, 8151 |
  | `UnexpectedResultException` (new) | ProtocolException | 8152, 8154, were `IntegrationException::eventSubstituted()` and `unexpectedResult()` |

- Factories pass an `EdCode` case; `$errorCode` is the case and
  `getCode()` its integer. Messages start with `[ED_81xx]`, name the
  listener, class, service or configuration path in single quotes, and no
  longer repeat a rejected pattern or number, nor the container's message,
  which stays the previous exception. `MiddlewareException::invalidArgument()`
  and `ProviderException::invalidPattern()` lose the value parameter.
- `ExceptionTest` checks every factory's code, family and whole message;
  `CodeBlockRegistryTest` checks the table, the CODE-BLOCKS.md row and the
  layout. The row moves from claimed to released, in kariricode/exception,
  when 4.1.0 is tagged.

## Consequences

### Positive

- One exception model across the components: edges and logs read the same
  `errorCode`, prefix and family everywhere, and map families to transport
  errors without knowing this package.

### Negative

- `kariricode/exception` ^2.0.2 is a runtime dependency; it builds on
  kariricode/contract alone.
- The SPL parent follows the family: Configuration exceptions are
  `\InvalidArgumentException`s, ListenerResolutionException a
  `\LogicException`, UnexpectedResultException an
  `\UnexpectedValueException`; only IntegrationException stays a
  `\RuntimeException`.
- Catching `ProviderException` no longer catches container failures, and
  catching `IntegrationException` no longer catches incompatible or
  unexpected collaborators.

4.1.0 is the first release of the package on Packagist, so these changes
ship with it.

## Alternatives Considered

| Alternative | Why not |
|---|---|
| Keep the abstract root class and add the contract interfaces to it | the root would implement no family or every family; a class has one parent, and for the concrete exceptions it has to be the family base |
| Keep `resolutionFailed()` in `ProviderException`, family Configuration | a container that throws is not a misconfiguration of the provider; the contract's ContainerFailure family names exactly that |
| Keep integer constants next to the enum | two places would define a code |

## References

- KaririCode Specification V4.3.3 §8.4, §10; errata E-003, E-047.
- kariricode/exception 2.0.2: `ErrorCode`, `ErrorCodeTable`, the family
  bases and CODE-BLOCKS.md — https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
- kariricode/template ADR-011.
