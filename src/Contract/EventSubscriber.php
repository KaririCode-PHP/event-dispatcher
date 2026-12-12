<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Contract;

/**
 * A class that declares its own event bindings: event type, method and
 * priority, in one place.
 *
 * getSubscribedEvents() maps an event type to one of three shapes, those of
 * Symfony's EventSubscriberInterface: `'method'` (priority 0),
 * `['method', priority]`, or `[['method', priority], ...]` for several
 * methods.
 *
 * Preconditions: every referenced method is public; a malformed entry
 * throws InvalidListenerException (ED_8117) when the subscriber is bound.
 *
 * Thread-safety: implementations should return the same map on every call.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     public static function getSubscribedEvents(): array
 *     {
 *         return [UserCreated::class => 'onUserCreated', OrderPlaced::class => ['onOrderPlaced', 100]];
 *     }
 *
 * References: SPEC-001; Spec V4.3.3 §16.3, §18 (no Interface suffix).
 * ARFA 1.3 P4: bindings independent of transport.
 *
 * @see https://www.php-fig.org/psr/psr-14/#listener-provider
 *
 * @api
 */
interface EventSubscriber
{
    /**
     * @return array<string, string|array<int, mixed>>
     */
    public function getSubscribedEvents(): array;
}
