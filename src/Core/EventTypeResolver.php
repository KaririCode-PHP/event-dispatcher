<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Core;

/**
 * Resolves every type an event is an instance of.
 *
 * PSR-14 requires listener providers to treat parent types identically
 * to the event's own type. All providers in this package match
 * registrations against the list returned here: the concrete class,
 * its parent classes (nearest first) and every implemented interface.
 *
 * ARFA 1.3 P4 (Protocol Agnosticism): matching depends only on the PHP
 * type system. Spec V4.0 Type Taxonomy: stateless service.
 *
 * @see https://www.php-fig.org/psr/psr-14/#listener-provider
 *
 * @package KaririCode\EventDispatcher\Core
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @license MIT
 * @since   4.1.0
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
