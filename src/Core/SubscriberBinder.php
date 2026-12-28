<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Core;

use KaririCode\EventDispatcher\Contract\EventSubscriber;
use KaririCode\EventDispatcher\Contract\ListenerProvider;
use KaririCode\EventDispatcher\Exception\InvalidListenerException;

/**
 * Registers the bindings an EventSubscriber declares, for
 * EventDispatcher::subscribe() and both discovery bridges alike.
 *
 * Before 4.1.0 the parsing was duplicated and skipped malformed entries
 * silently.
 *
 * Preconditions: the provider supports registration
 * (Contract\ListenerProvider).
 *
 * Thread-safety: stateless.
 *
 * Side effects: registers listeners on the provider, all of a subscriber's or
 * none; bindings() lists them without registering. A malformed binding
 * throws InvalidListenerException (ED_8117), a method that is not public
 * ED_8114.
 *
 * Example:
 *
 * ```php
 * use KaririCode\EventDispatcher\Contract\EventSubscriber;
 * use KaririCode\EventDispatcher\Core\ListenerProvider;
 * use KaririCode\EventDispatcher\Core\SubscriberBinder;
 *
 * final class OrderPlaced
 * {
 *     public function __construct(public string $orderId) {}
 * }
 *
 * final class OrderSubscriber implements EventSubscriber
 * {
 *     public array $log = [];
 *     public function getSubscribedEvents(): array
 *     {
 *         return [OrderPlaced::class => [['reserveStock', 100], ['sendReceipt']]];
 *     }
 *     public function reserveStock(OrderPlaced $event): void { $this->log[] = 'stock'; }
 *     public function sendReceipt(OrderPlaced $event): void { $this->log[] = 'receipt'; }
 * }
 *
 * $provider = new ListenerProvider();
 *
 * $count = (new SubscriberBinder())->bind(new OrderSubscriber(), $provider);
 *
 * assert($count === 2 && $provider->listenerCount(OrderPlaced::class) === 2);
 * ```
 *
 * References: SPEC-001; Spec V4.3.3 §8.4, §28 (Fail Fast). ARFA 1.3 P4:
 * bindings independent of transport.
 *
 * @see https://www.php-fig.org/psr/psr-14/#listener-provider
 *
 * @api
 */
final readonly class SubscriberBinder
{
    /**
     * @return int number of listeners registered
     *
     * @throws InvalidListenerException on a malformed binding or a non-public method
     */
    public function bind(EventSubscriber $subscriber, ListenerProvider $provider): int
    {
        $bindings = $this->bindings($subscriber);

        foreach ($bindings as [$eventName, , $listener, $priority]) {
            $provider->listen(eventName: $eventName, listener: $listener, priority: $priority);
        }

        return count($bindings);
    }

    /**
     * Lists the listeners a subscriber declares, each one checked, without registering any.
     *
     * @return list<array{string, string, callable, int}> event name, method, listener and priority
     *
     * @throws InvalidListenerException on a malformed binding or a non-public method
     */
    public function bindings(EventSubscriber $subscriber): array
    {
        $bindings = [];

        foreach ($subscriber->getSubscribedEvents() as $eventName => $spec) {
            foreach ($this->normalize(subscriber: $subscriber, eventName: $eventName, spec: $spec) as [$method, $priority]) {
                $listener = [$subscriber, $method];

                if (!is_callable($listener)) {
                    throw InvalidListenerException::invalidMethod($subscriber::class, $method);
                }

                $bindings[] = [$eventName, $method, $listener, $priority];
            }
        }

        return $bindings;
    }

    /**
     * @return list<array{string, int}>
     *
     * @throws InvalidListenerException for a spec of another shape, or a list in place of the map of event names
     */
    private function normalize(EventSubscriber $subscriber, int|string $eventName, mixed $spec): array
    {
        if (is_int($eventName)) {
            throw InvalidListenerException::invalidSubscription($subscriber::class, (string) $eventName);
        }

        if (is_string($spec)) {
            return [[$spec, 0]];
        }

        if (!is_array($spec) || $spec === []) {
            throw InvalidListenerException::invalidSubscription($subscriber::class, $eventName);
        }

        if (is_string($spec[0] ?? null)) {
            return [$this->binding(subscriber: $subscriber, eventName: $eventName, entry: $spec)];
        }

        $bindings = [];
        foreach ($spec as $entry) {
            if (!is_array($entry)) {
                throw InvalidListenerException::invalidSubscription($subscriber::class, $eventName);
            }
            $bindings[] = $this->binding(subscriber: $subscriber, eventName: $eventName, entry: $entry);
        }

        return $bindings;
    }

    /**
     * @param array<mixed> $entry
     *
     * @return array{string, int}
     */
    private function binding(EventSubscriber $subscriber, string $eventName, array $entry): array
    {
        $method = $entry[0] ?? null;
        $priority = $entry[1] ?? 0;

        if (!is_string($method) || !is_int($priority)) {
            throw InvalidListenerException::invalidSubscription($subscriber::class, $eventName);
        }

        return [$method, $priority];
    }
}
