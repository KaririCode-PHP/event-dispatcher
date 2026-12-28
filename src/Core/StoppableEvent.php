<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Core;

use KaririCode\EventDispatcher\ValueObject\EventMetadata;
use Psr\EventDispatcher\StoppableEventInterface;

/**
 * Base of events whose listeners may halt propagation: once a listener
 * calls stopPropagation(), the dispatcher invokes no further listener.
 *
 * Typical of a "first responder" event, where one listener resolves the
 * request and the rest must not run. The stop flag is the only mutable
 * state; subclasses keep their data in readonly properties. Because of the
 * flag the class is not readonly, so PHP forbids readonly subclasses: use
 * Event for immutable events.
 *
 * Preconditions: subclasses declare their data readonly.
 *
 * Thread-safety: the flag belongs to one dispatch of one event.
 *
 * Side effects: stopPropagation() sets the flag; it never clears.
 *
 * Example:
 *
 * ```php
 * use KaririCode\EventDispatcher\Core\EventDispatcher;
 * use KaririCode\EventDispatcher\Core\ListenerProvider;
 * use KaririCode\EventDispatcher\Core\StoppableEvent;
 *
 * final class RouteRequested extends StoppableEvent
 * {
 *     public ?string $handler = null;
 * }
 * $dispatcher = new EventDispatcher(new ListenerProvider());
 * $dispatcher->listen(RouteRequested::class, static function (RouteRequested $event): void {
 *     $event->handler = 'checkout';
 *     $event->stopPropagation();
 * });
 * $dispatcher->listen(RouteRequested::class, static function (RouteRequested $event): void {
 *     $event->handler = 'not found';
 * });
 *
 * assert($dispatcher->dispatch(new RouteRequested())->handler === 'checkout');
 * ```
 *
 * References: ADR-007; Spec V4.3.3 §5.3, §8.5. ARFA 1.3 P1: the data stays
 * immutable; only the control flag changes, through a method.
 *
 * @see https://www.php-fig.org/psr/psr-14/#stoppable-events
 *
 * @api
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
