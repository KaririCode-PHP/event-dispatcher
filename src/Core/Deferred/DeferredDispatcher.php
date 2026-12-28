<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Core\Deferred;

use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Buffers events and dispatches them later through a PSR-14 dispatcher, so
 * listeners never see state that a transaction rolled back.
 *
 * Defer while a unit of work is open, flush() after commit, discard() on
 * rollback. It is deliberately not a PSR-14 EventDispatcherInterface:
 * PSR-14 forbids returning to the emitter before every listener has run,
 * and deferral is exactly that.
 *
 * Preconditions: an emitter that needs listener results uses the inner
 * dispatcher directly.
 *
 * Thread-safety: the buffer is mutable; one instance per unit of work.
 *
 * Side effects: flush() dispatches in FIFO order. Events deferred during a
 * flush wait for the next one, so a flush always ends. When the inner
 * dispatcher throws, the events after the failing one return to the head of
 * the buffer and the throwable propagates; the failing event is not
 * re-queued, because some of its listeners may already have run
 * (at-most-once).
 *
 * Example:
 *
 * ```php
 * use KaririCode\EventDispatcher\Core\Deferred\DeferredDispatcher;
 * use KaririCode\EventDispatcher\Core\EventDispatcher;
 * use KaririCode\EventDispatcher\Core\ListenerProvider;
 *
 * final class OrderPlaced
 * {
 *     public function __construct(public string $orderId) {}
 * }
 *
 * $provider = new ListenerProvider();
 * $dispatcher = new EventDispatcher($provider);
 * $deferred = new DeferredDispatcher($dispatcher);
 *
 * $deferred->defer(new OrderPlaced('A-1001'));
 * assert($deferred->pendingCount() === 1);   // nothing dispatched before the commit
 *
 * $dispatched = $deferred->flush();
 * assert($dispatched[0]->orderId === 'A-1001' && $deferred->pendingCount() === 0);
 * ```
 *
 * References: ADR-004; Spec V4.3.3 §5.3, §12. ARFA 1.3 P1: events are
 * dispatched unchanged, in the order they were deferred.
 *
 * @see https://www.php-fig.org/psr/psr-14/#dispatcher
 *
 * @api
 */
final class DeferredDispatcher
{
    /** @var list<object> */
    private array $buffer = [];

    public function __construct(
        private readonly EventDispatcherInterface $inner,
    ) {}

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
        $remaining = [];
        $failure = null;

        foreach ($batch as $index => $event) {
            try {
                $dispatched[] = $this->inner->dispatch($event);
            } catch (\Throwable $failure) {
                $remaining = array_slice($batch, $index + 1);

                break;
            }
        }

        if ($failure !== null) {
            // The events after the failing one go back in front of those deferred meanwhile.
            $this->buffer = [...$remaining, ...$this->buffer];

            throw $failure;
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
