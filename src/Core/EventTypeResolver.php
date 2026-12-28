<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Core;

/**
 * Lists every type an event is an instance of, so providers match parent
 * classes and interfaces as PSR-14 requires.
 *
 * The list is the concrete class, then its parent classes (nearest first),
 * then every implemented interface.
 *
 * Preconditions: none.
 *
 * Thread-safety: stateless.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\EventDispatcher\Core\EventTypeResolver;
 *
 * interface DomainEvent {}
 * class OrderEvent {}
 * final class OrderPlaced extends OrderEvent implements DomainEvent {}
 *
 * $types = (new EventTypeResolver())->resolve(new OrderPlaced());
 *
 * assert(in_array(OrderEvent::class, $types, true) && in_array(DomainEvent::class, $types, true));
 * ```
 *
 * References: ADR-001; Spec V4.3.3 §14. ARFA 1.3 P4: matching depends only
 * on the PHP type system.
 *
 * @see https://www.php-fig.org/psr/psr-14/#listener-provider
 *
 * @api
 */
final readonly class EventTypeResolver
{
    /**
     * @return list<string> class, parents (nearest first), then interfaces
     */
    public function resolve(object $event): array
    {
        // Both return false only for a class name that cannot be loaded; an
        // object's class is always loaded.
        $parents = class_parents($event);
        $interfaces = class_implements($event);

        return [
            $event::class,
            ...array_values($parents === false ? [] : $parents),
            ...array_values($interfaces === false ? [] : $interfaces),
        ];
    }
}
