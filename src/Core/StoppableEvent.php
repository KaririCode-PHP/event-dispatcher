<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Core;

use KaririCode\EventDispatcher\ValueObject\EventMetadata;
use Psr\EventDispatcher\StoppableEventInterface;

/**
 * Base class for events whose listeners may halt propagation.
 *
 * Implements PSR-14 StoppableEventInterface: once a listener calls
 * stopPropagation(), the dispatcher invokes no further listeners.
 * Typical use is a "first responder" event where one listener resolves
 * the request (e.g. matches a route) and the rest must not run.
 *
 * The propagation flag is the only mutable state; event data declared
 * by subclasses should still use `public readonly` properties. Because
 * the flag is mutable this class is not `readonly`, and PHP therefore
 * forbids `readonly` subclasses — use Event for immutable events.
 *
 * ARFA 1.3 P1: data immutable, control flag explicit. Spec V4.0 Type
 * Taxonomy: Entity (controlled mutation behind a method).
 *
 * @see https://www.php-fig.org/psr/psr-14/#stoppable-events
 *
 * @package KaririCode\EventDispatcher\Core
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @license MIT
 * @since   4.1.0
 */
abstract class StoppableEvent implements StoppableEventInterface
{
    public readonly EventMetadata $metadata;

    private bool $propagationStopped = false;

    public function __construct(?EventMetadata $metadata = null)
    {
        $this->metadata = $metadata ?? EventMetadata::create($this);
    }

    public function isPropagationStopped(): bool
    {
        return $this->propagationStopped;
    }

    /**
     * Halts propagation: the dispatcher calls no further listeners.
     */
    public function stopPropagation(): void
    {
        $this->propagationStopped = true;
    }
}
