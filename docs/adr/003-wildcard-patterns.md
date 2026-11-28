# ADR-003: Namespace Wildcard Pattern Matching

## Status

Accepted — V4.0.0 · Revised V4.1.0

## Date

2026-03-01 · revised 2026-09-30

## Context

Applications listen to groups of events by namespace — an audit logger for
everything under `App\Event\User\`. PSR-14 does not address patterns, but it
does require that "Listener Providers MUST treat parent types identically to
the Event's own type when determining listener applicability".

### Prior Art

- **Laravel** — wildcard listeners on string event names (`event.*`).
- **Symfony / League Event** — match exact event names or classes only.

## Decision

`WildcardProvider` accepts patterns made of a type-name prefix followed by a
single trailing `*`; a lone `*` matches every event.

```php
$wildcard->listen('App\Event\User\*', $auditLogger);   // App\Event\User\... at any depth
$wildcard->listen('*', $debugTap);                      // every event
```

Matching is recursive over namespaces (`App\Event\*` also matches
`App\Event\User\ProfileUpdated`) and ordered like every other provider
(priority descending, FIFO on ties — ADR-001).

### Revision 4.1.0

1. **Hierarchy-aware.** The prefix is tested against the event's class, parents
   and interfaces. A class declared elsewhere that extends
   `App\Event\User\Created` now reaches `App\Event\User\*` listeners, as the
   PSR-14 parent-type rule requires. Each listener is yielded at most once.
2. **Stricter validation.** Exactly one `*`, at the end. 4.0.x accepted
   `App\*\Created*`, which could never match anything.
3. **Composition actually works.** The documented
   `new EventDispatcher(new AggregateProvider($exact, $wildcard))` raised a
   TypeError in 4.0.x because the dispatcher only accepted its own provider
   contract; it now accepts any PSR-14 provider.
4. `AggregateProvider` no longer uses `yield from`, whose repeated keys made
   `iterator_to_array()` with preserved keys drop listeners.

## Consequences

### Positive

- One simple rule: "prefix plus star".
- Composable with exact-match providers through `AggregateProvider`.
- Consistent with PSR-14 parent-type semantics.

### Negative

- No single-level glob: `App\Event\*` always includes sub-namespaces.
- Because base types are matched too, a pattern covering the namespace of a
  base class or interface covers its subtypes: `KaririCode\*` matches every
  event that extends `KaririCode\EventDispatcher\Core\Event`. Scope patterns to
  application namespaces.
- O(patterns × types) scan per dispatch; fine for tens of patterns, wrap the
  composite in `CachedProvider` for hot paths.
- Priorities are not merged with other providers (ADR-001).

## Alternatives Considered

1. **Regular expressions** — rejected: hard to validate, ReDoS risk.
2. **Single-level globs** — rejected: recursive prefixes cover more real cases;
   narrower prefixes approximate single level.
3. **`fnmatch()`** — rejected: platform-dependent behaviour and `/` semantics
   unrelated to PHP namespaces.

## References

- PSR-14 §Listener Provider — https://www.php-fig.org/psr/psr-14/#listener-provider
- Laravel — Wildcard Event Listeners — https://laravel.com/docs/events
- ARFA 1.3 — P4 (Protocol Agnosticism)
