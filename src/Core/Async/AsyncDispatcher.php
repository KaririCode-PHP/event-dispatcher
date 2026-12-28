<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Core\Async;

use KaririCode\EventDispatcher\Core\ListenerNameResolver;
use KaririCode\EventDispatcher\Exception\InvalidListenerException;
use KaririCode\EventDispatcher\ValueObject\DispatchResult;
use KaririCode\EventDispatcher\ValueObject\EventMetadata;
use KaririCode\EventDispatcher\ValueObject\ListenerResult;
use Psr\EventDispatcher\ListenerProviderInterface;
use Psr\EventDispatcher\StoppableEventInterface;

/**
 * Cooperative scheduler for listeners that suspend: each listener runs in
 * its own fiber, in provider order, and suspended listeners resume
 * round-robin until all have finished.
 *
 * Listeners that never suspend behave exactly as with EventDispatcher. It is
 * deliberately not a PSR-14 EventDispatcherInterface: PSR-14 runs listeners
 * one after another, while here a listener may start before an earlier,
 * suspended one has finished, so it cannot stand in for a PSR-14 dispatcher.
 *
 * Preconditions: listeners suspend only with Fiber::suspend() and are not
 * driven by another scheduler (Revolt, AMPHP, Swoole, KaririCode EventLoop),
 * which this class would resume out of band; for non-blocking I/O use
 * kariricode/async.
 *
 * Thread-safety: holds no mutable state; one dispatch owns its fibers.
 *
 * Side effects: runs the listeners. The first throwable, at start or on
 * resume, reaches the caller unchanged; no further listener starts, and
 * the listeners still suspended are never resumed (PHP unwinds them,
 * running their finally blocks).
 *
 * Example:
 *
 * ```php
 * use KaririCode\EventDispatcher\Core\Async\AsyncDispatcher;
 * use KaririCode\EventDispatcher\Core\ListenerProvider;
 *
 * final class OrderPlaced
 * {
 *     public function __construct(public string $orderId) {}
 * }
 *
 * $trace = new ArrayObject();
 * $provider = new ListenerProvider();
 * foreach (['invoice', 'receipt'] as $job) {
 *     $provider->listen(OrderPlaced::class, static function () use ($trace, $job): void {
 *         $trace[] = "{$job} start";
 *         Fiber::suspend();   // waiting for I/O
 *         $trace[] = "{$job} done";
 *     });
 * }
 *
 * (new AsyncDispatcher($provider))->dispatch(new OrderPlaced('A-1001'));
 *
 * assert($trace->getArrayCopy() === [
 *     'invoice start', 'receipt start', 'invoice done', 'receipt done',
 * ]);
 * ```
 *
 * References: ADR-006; SPEC-001; Spec V4.3.3 §12, §30. ARFA 1.3 P1: the
 * same event instance reaches every listener.
 *
 * @see https://www.php.net/manual/en/language.fibers.php
 * @see https://www.php-fig.org/psr/psr-14/#dispatcher
 *
 * @api
 */
final readonly class AsyncDispatcher
{
    public function __construct(
        private ListenerProviderInterface $provider,
        private ListenerNameResolver $nameResolver = new ListenerNameResolver(),
    ) {}

    /**
     * Runs all relevant listeners cooperatively and returns the event.
     *
     * @throws \Throwable the first throwable raised by any listener
     */
    public function dispatch(object $event): object
    {
        $running = [];

        /** @var mixed $listener Psalm reports MixedAssignment for any mixed value, even one narrowed next; PSR-14 types the listeners as iterable, and each is checked before use (E-077). */
        foreach ($this->provider->getListenersForEvent($event) as $listener) {
            if ($event instanceof StoppableEventInterface && $event->isPropagationStopped()) {
                break;
            }

            $fiber = $this->fiberFor($listener, $event);
            $fiber->start();

            if (!$fiber->isTerminated()) {
                $running[] = $fiber;
            }
        }

        while ($running !== []) {
            $stillRunning = [];

            foreach ($running as $fiber) {
                $fiber->resume();

                if (!$fiber->isTerminated()) {
                    $stillRunning[] = $fiber;
                }
            }

            $running = $stillRunning;
        }

        return $event;
    }

    /**
     * Runs listeners one at a time (each driven to completion inside its
     * Fiber) and records every outcome instead of throwing.
     */
    public function dispatchWithResult(object $event): DispatchResult
    {
        $metadata = EventMetadata::create($event);
        $start = hrtime(true);
        $listenerResults = [];
        $propagationStopped = false;

        /** @var mixed $listener Psalm reports MixedAssignment for any mixed value, even one narrowed next; PSR-14 types the listeners as iterable, and each is checked before use (E-077). */
        foreach ($this->provider->getListenersForEvent($event) as $listener) {
            if ($event instanceof StoppableEventInterface && $event->isPropagationStopped()) {
                $propagationStopped = true;

                break;
            }

            $listener = $this->callable($listener);
            $listenerName = $this->nameResolver->resolve($listener);
            $listenerStart = hrtime(true);

            try {
                $fiber = $this->fiberFor($listener, $event);
                $fiber->start();

                while (!$fiber->isTerminated()) {
                    $fiber->resume();
                }

                $listenerResults[] = new ListenerResult(
                    listenerName: $listenerName,
                    durationMs: (float) (hrtime(true) - $listenerStart) / 1e6,
                    succeeded: true,
                );
            } catch (\Throwable $e) {
                $listenerResults[] = new ListenerResult(
                    listenerName: $listenerName,
                    durationMs: (float) (hrtime(true) - $listenerStart) / 1e6,
                    succeeded: false,
                    error: $e,
                );
            }
        }

        return new DispatchResult(
            event: $event,
            metadata: $metadata,
            listenersInvoked: count($listenerResults),
            propagationStopped: $propagationStopped,
            durationMs: (float) (hrtime(true) - $start) / 1e6,
            listenerResults: $listenerResults,
        );
    }

    /**
     * @phpstan-return \Fiber<mixed, mixed, mixed, mixed>
     * @psalm-return \Fiber Psalm 6 declares no template parameters on Fiber
     */
    private function fiberFor(mixed $listener, object $event): \Fiber
    {
        $listener = $this->callable($listener);

        return new \Fiber(static function () use ($listener, $event): void {
            $listener($event);
        });
    }

    private function callable(mixed $listener): callable
    {
        if (!is_callable($listener)) {
            throw InvalidListenerException::notCallable($listener);
        }

        return $listener;
    }
}
