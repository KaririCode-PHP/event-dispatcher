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
 * PSR-14 event dispatcher with middleware, subscribers and dispatch results.
 *
 * dispatch() is strictly PSR-14: listeners run synchronously in provider
 * order, propagation is checked before each listener, and a listener's
 * throwable stops dispatch and reaches the emitter unchanged. The other
 * public methods are additive and never change those semantics.
 *
 * Any PSR-14 ListenerProviderInterface can be composed (ListenerProvider,
 * CachedProvider, AggregateProvider, WildcardProvider, ContainerProvider,
 * third-party). listen() and subscribe() additionally need a provider
 * implementing Contract\ListenerProvider; with any other provider they
 * throw ProviderException::registrationNotSupported().
 *
 * Middleware wraps each listener invocation (outermost = first added).
 *
 * ARFA 1.3 P2 (Reactive Flow Composition) and P5 (Continuous
 * Observability). Spec V4.0 Type Taxonomy: Entity (middleware list).
 *
 * @see https://www.php-fig.org/psr/psr-14/#dispatcher
 *
 * @package KaririCode\EventDispatcher\Core
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @license MIT
 * @since   4.0.0
 */
final class EventDispatcher implements EventDispatcherInterface
{
    /** @var list<ListenerMiddleware> */
    private array $middleware = [];

    public function __construct(
        public readonly ListenerProviderInterface $provider,
        private readonly ListenerNameResolver $nameResolver = new ListenerNameResolver(),
        private readonly SubscriberBinder $subscriberBinder = new SubscriberBinder(),
    ) {
    }

    // ── PSR-14 ───────────────────────────────────────────────────────────

    /**
     * Invokes every relevant listener, in provider order, and returns the
     * same event instance. A listener's throwable propagates unchanged.
     */
    public function dispatch(object $event): object
    {
        /** @var mixed $listener PSR-14 types the listeners as iterable[callable]; each is checked before use. */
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
        /** @var mixed $listener PSR-14 types the listeners as iterable[callable]; each is checked before use. */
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
        $this->registrableProvider()->listen($eventName, $listener, $priority);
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
                $middleware->process($e, $listenerName, $chain);
            };
        }

        $chain($event);
    }
}
