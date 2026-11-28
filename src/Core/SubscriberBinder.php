<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Core;

use KaririCode\EventDispatcher\Contract\EventSubscriber;
use KaririCode\EventDispatcher\Contract\ListenerProvider;
use KaririCode\EventDispatcher\Exception\InvalidListenerException;

/**
 * Registers the bindings declared by an EventSubscriber.
 *
 * Single implementation of the subscriber shape parsing used by both
 * EventDispatcher::subscribe() and ConfiguratorBridge (before 4.1.0 the
 * parsing was duplicated and silently skipped malformed entries).
 *
 * ARFA 1.3 P4. Spec V4.0: stateless service, Fail Fast on bad input.
 *
 * @see https://www.php-fig.org/psr/psr-14/#listener-provider
 *
 * @package KaririCode\EventDispatcher\Core
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @license MIT
 * @since   4.1.0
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
        $registered = 0;

        foreach ($subscriber->getSubscribedEvents() as $eventName => $spec) {
            foreach ($this->normalize($subscriber, $eventName, $spec) as [$method, $priority]) {
                $listener = [$subscriber, $method];

                if (!is_callable($listener)) {
                    throw InvalidListenerException::invalidMethod($subscriber::class, $method);
                }

                $provider->listen($eventName, $listener, $priority);
                ++$registered;
            }
        }

        return $registered;
    }

    /**
     * @return list<array{string, int}>
     */
    private function normalize(EventSubscriber $subscriber, string $eventName, mixed $spec): array
    {
        if (is_string($spec)) {
            return [[$spec, 0]];
        }

        if (!is_array($spec) || $spec === []) {
            throw InvalidListenerException::invalidSubscription($subscriber::class, $eventName);
        }

        if (is_string($spec[0] ?? null)) {
            return [$this->binding($subscriber, $eventName, $spec)];
        }

        $bindings = [];
        foreach ($spec as $entry) {
            if (!is_array($entry)) {
                throw InvalidListenerException::invalidSubscription($subscriber::class, $eventName);
            }
            $bindings[] = $this->binding($subscriber, $eventName, $entry);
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
