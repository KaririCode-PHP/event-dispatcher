<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Core;

use KaririCode\EventDispatcher\Contract\EventSubscriber;
use KaririCode\EventDispatcher\Contract\ListenerMiddleware;
use KaririCode\EventDispatcher\Contract\ListenerProvider as ListenerProviderContract;
use KaririCode\EventDispatcher\Exception\InvalidListenerException;
use KaririCode\EventDispatcher\Exception\ProviderException;
use KaririCode\EventDispatcher\ValueObject\DispatchResult;
use KaririCode\EventDispatcher\ValueObject\EventMetadata;
use KaririCode\EventDispatcher\ValueObject\ListenerResult;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\EventDispatcher\ListenerProviderInterface;
use Psr\EventDispatcher\StoppableEventInterface;

/**
 * Announces what happened to every listener registered for it, so the code that
 * raises an event does not know who reacts. A PSR-14 dispatcher, with listener
 * middleware, subscribers and dispatch results on top.
 *
 * dispatch() is strictly PSR-14: listeners run synchronously in provider
 * order, propagation is checked before each listener, and a listener's
 * throwable stops the dispatch and reaches the emitter unchanged. The other
 * public methods add to it and never change those rules. Any PSR-14
 * provider can be composed; listen() and subscribe() also need a
 * Contract\ListenerProvider and otherwise throw
 * ProviderException::registrationNotSupported() (ED_8123).
 *
 * Preconditions: middleware is added before dispatching; the first added is
 * the outermost.
 *
 * Thread-safety: the middleware list is mutable; configure it at bootstrap.
 *
 * Side effects: invokes listeners and middleware.
 *
 * Example:
 *
 * ```php
 * use KaririCode\EventDispatcher\Core\EventDispatcher;
 * use KaririCode\EventDispatcher\Core\ListenerProvider;
 *
 * final class OrderPlaced
 * {
 *     public function __construct(public string $orderId) {}
 * }
 *
 * $sent = [];
 * $dispatcher = new EventDispatcher(new ListenerProvider());
 * $dispatcher->listen(OrderPlaced::class, static function (OrderPlaced $event) use (&$sent): void {
 *     $sent[] = $event->orderId;
 * });
 *
 * $event = $dispatcher->dispatch(new OrderPlaced('A-1001'));
 *
 * assert($sent === [$event->orderId]);
 * ```
 *
 * References: ADR-001, ADR-002; SPEC-001; Spec V4.3.3 §8, §28. ARFA 1.3
 * P1 and P5: the same instance reaches every listener; outcomes are
 * observable through middleware and DispatchResult.
 *
 * @see https://www.php-fig.org/psr/psr-14/#dispatcher
 *
 * @api
 */
final class EventDispatcher implements EventDispatcherInterface
{
    /** @var list<ListenerMiddleware> */
    private array $middleware = [];

    public function __construct(
        public readonly ListenerProviderInterface $provider,
        private readonly ListenerNameResolver $nameResolver = new ListenerNameResolver(),
        private readonly SubscriberBinder $subscriberBinder = new SubscriberBinder(),
    ) {}

    // ── PSR-14 ───────────────────────────────────────────────────────────

    /**
     * Invokes every relevant listener, in provider order, and returns the
     * same event instance. A listener's throwable propagates unchanged.
     */
    public function dispatch(object $event): object
    {
        /** @var mixed $listener Psalm reports MixedAssignment for any mixed value, even one narrowed next; PSR-14 types the listeners as iterable, and each is checked before use (E-077). */
        foreach ($this->provider->getListenersForEvent($event) as $listener) {
            if ($event instanceof StoppableEventInterface && $event->isPropagationStopped()) {
                break;
            }

            $this->invokeListener($event, $this->callable($listener));
        }

        return $event;
    }

    // ── Extended API ─────────────────────────────────────────────────────

    /**
     * Dispatches and reports every listener outcome instead of throwing.
     *
     * Not PSR-14 error handling by design: a failing listener is recorded
     * in the result and the remaining listeners still run. Use it for
     * fire-and-forget notifications where the emitter must not fail.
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
                $this->invokeListener($event, $listener);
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
     * Dispatches until the condition over the event returns true.
     *
     * After each listener, `$condition($event)` is evaluated and the first
     * true result ends the loop. Listener return values are ignored
     * (PSR-14), so listeners signal a hit through event state.
     *
     * @param \Closure(object): bool $condition
     */
    public function dispatchUntil(object $event, \Closure $condition): object
    {
        /** @var mixed $listener Psalm reports MixedAssignment for any mixed value, even one narrowed next; PSR-14 types the listeners as iterable, and each is checked before use (E-077). */
        foreach ($this->provider->getListenersForEvent($event) as $listener) {
            if ($event instanceof StoppableEventInterface && $event->isPropagationStopped()) {
                break;
            }

            $this->invokeListener($event, $this->callable($listener));

            if ($condition($event)) {
                break;
            }
        }

        return $event;
    }

    /**
     * Registers a listener on the composed provider.
     *
     * @throws ProviderException when the provider does not support registration
     */
    public function listen(string $eventName, callable $listener, int $priority = 0): void
    {
        $this->registrableProvider()->listen(eventName: $eventName, listener: $listener, priority: $priority);
    }

    /**
     * Registers every binding declared by the subscriber.
     *
     * @return int number of listeners registered
     *
     * @throws ProviderException when the provider does not support registration
     */
    public function subscribe(EventSubscriber $subscriber): int
    {
        return $this->subscriberBinder->bind($subscriber, $this->registrableProvider());
    }

    // ── Middleware ───────────────────────────────────────────────────────

    /**
     * Adds middleware around every listener invocation.
     *
     * Registration order defines nesting: the first middleware added is
     * the outermost layer.
     */
    public function addMiddleware(ListenerMiddleware $middleware): void
    {
        $this->middleware[] = $middleware;
    }

    // ── Internal ─────────────────────────────────────────────────────────

    private function registrableProvider(): ListenerProviderContract
    {
        if (!$this->provider instanceof ListenerProviderContract) {
            throw ProviderException::registrationNotSupported($this->provider::class);
        }

        return $this->provider;
    }

    /**
     * PSR-14 obliges providers to return callables; a provider that does
     * not is a bug, reported here instead of as a TypeError deep inside
     * middleware.
     */
    private function callable(mixed $listener): callable
    {
        if (!is_callable($listener)) {
            throw InvalidListenerException::notCallable($listener);
        }

        return $listener;
    }

    private function invokeListener(object $event, callable $listener): void
    {
        if ($this->middleware === []) {
            $listener($event);

            return;
        }

        $listenerName = $this->nameResolver->resolve($listener);

        // Innermost link: a void wrapper, so listener return values are
        // dropped as PSR-14 requires.
        $chain = static function (object $e) use ($listener): void {
            $listener($e);
        };

        foreach (array_reverse($this->middleware) as $middleware) {
            $chain = static function (object $e) use ($middleware, $listenerName, $chain): void {
                $middleware->process(event: $e, listener: $listenerName, next: $chain);
            };
        }

        $chain($event);
    }
}
