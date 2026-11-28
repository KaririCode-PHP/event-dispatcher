<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Deferred;

use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Buffers events and dispatches them later through a PSR-14 dispatcher.
 *
 * Typical use is a unit of work: defer events while a transaction is
 * open, flush() after commit, discard() on rollback, so listeners never
 * observe state that was rolled back.
 *
 * Deliberately NOT a PSR-14 EventDispatcherInterface: PSR-14 forbids
 * returning to the emitter before every listener has run, and deferral
 * is exactly that. Emitters that need listener results must use the
 * inner dispatcher directly.
 *
 * flush() semantics:
 *   - events are dispatched in FIFO order through the inner dispatcher;
 *   - events deferred while flushing (e.g. by listeners) stay buffered
 *     for the next flush, so a flush always terminates;
 *   - if the inner dispatcher throws, the events after the failing one
 *     are returned to the head of the buffer and the throwable
 *     propagates; the failing event itself is not re-queued, because
 *     some of its listeners may already have run (at-most-once).
 *
 * ARFA 1.3 P2 (Reactive Flow Composition). Spec V4.0 Type Taxonomy:
 * Entity (mutable buffer behind explicit methods).
 *
 * @see https://www.php-fig.org/psr/psr-14/#dispatcher
 *
 * @package KaririCode\EventDispatcher\Deferred
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @license MIT
 * @since   4.0.0
 */
final class DeferredDispatcher
{
    /** @var list<object> */
    private array $buffer = [];

    public function __construct(
        private readonly EventDispatcherInterface $inner,
    ) {
    }

    /**
     * Buffers the event; its listeners run on the next flush().
     */
    public function defer(object $event): void
    {
        $this->buffer[] = $event;
    }

    /**
     * Dispatches the buffered events in FIFO order.
     *
     * @return list<object> the events returned by the inner dispatcher
     *
     * @throws \Throwable whatever the inner dispatcher throws
     */
    public function flush(): array
    {
        $batch = $this->buffer;
        $this->buffer = [];
        $dispatched = [];

        foreach ($batch as $index => $event) {
            try {
                $dispatched[] = $this->inner->dispatch($event);
            } catch (\Throwable $e) {
                $this->buffer = [...array_slice($batch, $index + 1), ...$this->buffer];

                throw $e;
            }
        }

        return $dispatched;
    }

    /**
     * Drops every buffered event without dispatching it.
     *
     * @return int number of events discarded
     */
    public function discard(): int
    {
        $count = count($this->buffer);
        $this->buffer = [];

        return $count;
    }

    public function pendingCount(): int
    {
        return count($this->buffer);
    }
}
