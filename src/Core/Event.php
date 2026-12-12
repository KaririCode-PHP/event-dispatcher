<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Core;

use KaririCode\EventDispatcher\ValueObject\EventMetadata;

/**
 * Optional base of immutable domain events: adds an EventMetadata envelope
 * (id, name, UTC timestamp, correlation and causation ids) to the event.
 *
 * PSR-14 accepts any object as an event. The class is readonly, so
 * subclasses are `final readonly class`; events whose listeners must halt
 * propagation extend StoppableEvent instead, since the stop flag is mutable
 * state.
 *
 * Preconditions: subclasses are readonly.
 *
 * Thread-safety: immutable after construction.
 *
 * Side effects: none; the metadata is created once, at construction.
 *
 * Example:
 *
 *     final readonly class UserCreated extends Event
 *     {
 *         public function __construct(public string $userId) { parent::__construct(); }
 *     }
 *
 * References: ADR-007; Spec V4.3.3 §5.2, §11. ARFA 1.3 P1: event data
 * cannot change after construction.
 *
 * @see https://www.php-fig.org/psr/psr-14/#events
 *
 * @api
 */
abstract readonly class Event
{
    public EventMetadata $metadata;

    public function __construct(?EventMetadata $metadata = null)
    {
        $this->metadata = $metadata ?? EventMetadata::create($this);
    }
}
