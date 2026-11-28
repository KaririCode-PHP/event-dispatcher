<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Async;

use KaririCode\EventDispatcher\Core\ListenerNameResolver;
use KaririCode\EventDispatcher\Exception\InvalidListenerException;
use KaririCode\EventDispatcher\ValueObject\DispatchResult;
use KaririCode\EventDispatcher\ValueObject\EventMetadata;
use KaririCode\EventDispatcher\ValueObject\ListenerResult;
use Psr\EventDispatcher\ListenerProviderInterface;
use Psr\EventDispatcher\StoppableEventInterface;

/**
 * Cooperative Fiber scheduler for listeners that call Fiber::suspend().
 *
 * dispatch() starts each listener in its own Fiber, in provider order,
 * and resumes suspended listeners round-robin until all have finished.
 * Listeners that never suspend behave exactly as with EventDispatcher.
 *
 * Deliberately NOT a PSR-14 EventDispatcherInterface: PSR-14 requires
 * listeners to run synchronously, one after another, while here a
 * listener may start before an earlier, suspended one has finished.
 * Injecting it where a PSR-14 dispatcher is expected would change the
 * emitter's semantics, so the interface is not implemented.
 *
 * Error handling follows PSR-14 anyway: the first throwable (at start or
 * on resume) propagates to the caller unchanged, no further listener is
 * started, and listeners still suspended at that point are never resumed
 * (PHP unwinds them, running their finally blocks).
 *
 * Limits: this is not an event loop. A listener suspended by another
 * scheduler (Revolt, AMPHP, Swoole coroutines, KaririCode EventLoop)
 * must not run here — this class would resume it out of band. For
 * non-blocking I/O use kariricode/async.
 *
 * ARFA 1.3 P2 (Reactive Flow Composition). Spec V4.0: explicit about
 * non-conformance instead of implementing an interface it cannot honour.
 *
 * @see https://www.php.net/manual/en/language.fibers.php
 * @see https://www.php-fig.org/psr/psr-14/#dispatcher
 *
 * @package KaririCode\EventDispatcher\Async
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @license MIT
 * @since   4.0.0
 */
final readonly class AsyncDispatcher
{
    public function __construct(
        private ListenerProviderInterface $provider,
        private ListenerNameResolver $nameResolver = new ListenerNameResolver(),
    ) {
    }

    /**
     * Runs all relevant listeners cooperatively and returns the event.
     *
     * @throws \Throwable the first throwable raised by any listener
     */
    public function dispatch(object $event): object
    {
        $running = [];

        /** @var mixed $listener PSR-14 types the listeners as iterable[callable]; each is checked before use. */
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

        /** @var mixed $listener PSR-14 types the listeners as iterable[callable]; each is checked before use. */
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
