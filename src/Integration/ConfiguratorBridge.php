<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Integration;

use KaririCode\EventDispatcher\Contract\EventSubscriber;
use KaririCode\EventDispatcher\Contract\ListenerProvider;
use KaririCode\EventDispatcher\Core\InstanceResolver;
use KaririCode\EventDispatcher\Core\LazyListener;
use KaririCode\EventDispatcher\Core\SubscriberBinder;
use KaririCode\EventDispatcher\Exception\InvalidListenerException;
use KaririCode\EventDispatcher\Exception\ProviderException;
use Psr\Container\ContainerInterface;

/**
 * Registers listeners and subscribers from a configuration array.
 *
 * Expected shape (e.g. loaded through kariricode/configurator):
 *
 * ```php
 * [
 *     'listeners' => [
 *         UserCreated::class => [
 *             ['service' => SendWelcomeEmail::class],                       // __invoke, priority 0
 *             ['service' => AuditLog::class, 'method' => 'record', 'priority' => -10],
 *         ],
 *     ],
 *     'subscribers' => [OrderSubscriber::class],
 * ]
 * ```
 *
 * With a container, listener services are wrapped in LazyListener and
 * resolved on first dispatch; without one they are instantiated now.
 * Every malformed entry fails fast with the offending config path
 * (before 4.1.0 bad entries raised PHP warnings or were skipped).
 *
 * ARFA 1.3 P4 (Protocol Agnosticism). Spec V4.0: Fail Fast, DRY
 * (subscriber parsing shared with EventDispatcher via SubscriberBinder).
 *
 * @see https://www.php-fig.org/psr/psr-11/
 *
 * @package KaririCode\EventDispatcher\Integration
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @license MIT
 * @since   4.0.0
 */
final readonly class ConfiguratorBridge
{
    private InstanceResolver $instances;

    public function __construct(
        private ListenerProvider $provider,
        private ?ContainerInterface $container = null,
        private SubscriberBinder $binder = new SubscriberBinder(),
    ) {
        $this->instances = new InstanceResolver($container);
    }

    /**
     * @param array<mixed> $config
     *
     * @return int number of listeners registered
     *
     * @throws ProviderException        on a malformed configuration entry
     * @throws InvalidListenerException on unknown classes or non-callable methods
     */
    public function registerFromConfig(array $config): int
    {
        $listeners = $config['listeners'] ?? [];
        $subscribers = $config['subscribers'] ?? [];

        if (!is_array($listeners)) {
            throw ProviderException::invalidConfiguration('listeners', 'an array keyed by event type');
        }
        if (!is_array($subscribers)) {
            throw ProviderException::invalidConfiguration('subscribers', 'a list of subscriber class names');
        }

        return $this->registerListeners($listeners) + $this->registerSubscribers($subscribers);
    }

    /**
     * @param array<mixed> $listeners
     */
    private function registerListeners(array $listeners): int
    {
        $registered = 0;

        foreach (array_keys($listeners) as $eventName) {
            $registered += $this->registerBindings($eventName, $listeners[$eventName]);
        }

        return $registered;
    }

    private function registerBindings(int|string $eventName, mixed $bindings): int
    {
        if (!is_string($eventName) || !is_array($bindings)) {
            throw ProviderException::invalidConfiguration("listeners.{$eventName}", 'a list of bindings');
        }

        foreach (array_keys($bindings) as $index) {
            $this->registerBinding($eventName, "listeners.{$eventName}.{$index}", $bindings[$index]);
        }

        return count($bindings);
    }

    private function registerBinding(string $eventName, string $path, mixed $binding): void
    {
        $serviceId = is_array($binding) ? ($binding['service'] ?? null) : null;
        $method = is_array($binding) ? ($binding['method'] ?? '__invoke') : null;
        $priority = is_array($binding) ? ($binding['priority'] ?? 0) : null;

        if (!is_string($serviceId) || !is_string($method) || !is_int($priority)) {
            throw ProviderException::invalidConfiguration(
                $path,
                "['service' => string, 'method' => ?string, 'priority' => ?int]",
            );
        }

        $this->provider->listen($eventName, $this->listener($serviceId, $method), $priority);
    }

    /**
     * @param array<mixed> $subscribers
     */
    private function registerSubscribers(array $subscribers): int
    {
        $registered = 0;

        foreach ($subscribers as $index => $subscriberClass) {
            if (!is_string($subscriberClass)) {
                throw ProviderException::invalidConfiguration("subscribers.{$index}", 'a class name');
            }

            $subscriber = $this->instances->resolve($subscriberClass);

            if (!$subscriber instanceof EventSubscriber) {
                throw InvalidListenerException::notASubscriber($subscriberClass);
            }

            $registered += $this->binder->bind($subscriber, $this->provider);
        }

        return $registered;
    }

    private function listener(string $serviceId, string $method): callable
    {
        if ($this->container !== null) {
            return new LazyListener($this->container, $serviceId, $method);
        }

        $instance = $this->instances->resolve($serviceId);
        $listener = $method === '__invoke' ? $instance : [$instance, $method];

        if (!is_callable($listener)) {
            throw InvalidListenerException::invalidMethod($serviceId, $method);
        }

        return $listener;
    }
}
