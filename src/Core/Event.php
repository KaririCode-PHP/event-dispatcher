<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Core;

use KaririCode\EventDispatcher\ValueObject\EventMetadata;

/**
 * Optional base class for immutable domain events.
 *
 * PSR-14 accepts any object as an event; extending this class only adds
 * an EventMetadata envelope (event id, name, UTC timestamp, correlation
 * and causation ids). The class is `readonly`, so subclasses are declared
 * `final readonly class` — PHP only lets readonly classes extend readonly
 * parents.
 *
 * Events whose listeners must be able to halt propagation extend
 * StoppableEvent instead: the stop flag is mutable state, which a
 * readonly class cannot hold.
 *
 * ARFA 1.3 P1 (Immutable State Transformation): event data cannot change
 * after construction. Spec V4.0 Type Taxonomy: Value Object.
 *
 * @see https://www.php-fig.org/psr/psr-14/#events
 *
 * @package KaririCode\EventDispatcher\Core
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @license MIT
 * @since   4.0.0
 */
abstract readonly class Event
{
    public EventMetadata $metadata;

    public function __construct(?EventMetadata $metadata = null)
    {
        $this->metadata = $metadata ?? EventMetadata::create($this);
    }
}
