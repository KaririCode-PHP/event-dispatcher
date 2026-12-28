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
 * Registers listeners and subscribers from a configuration array, such as
 * one loaded by kariricode/configurator.
 *
 * The shape: `listeners` maps an event type to a list of
 * `['service' => id, 'method' => ?string, 'priority' => ?int]` entries, and
 * `subscribers` lists subscriber class names. With a container, listener
 * services are wrapped in LazyListener and built on their first event;
 * without one they are built now.
 *
 * Preconditions: the provider supports registration.
 *
 * Thread-safety: with $refuseRepeats, keeps the bindings it registered;
 * registration mutates the provider.
 *
 * Side effects: registers listeners; may build services. Every entry is
 * checked and built before the first registration, and a provider that fails
 * midway has the earlier ones removed, so a call registers all or nothing.
 * A malformed entry throws ProviderException (ED_8124) with its
 * configuration path. A binding (event, service and method) listed twice, or
 * registered by an earlier call, runs its listener once per registration;
 * with $refuseRepeats it is refused in the same way, as 6.0.0 always will.
 *
 * Example:
 *
 * ```php
 * use KaririCode\EventDispatcher\Core\EventDispatcher;
 * use KaririCode\EventDispatcher\Core\ListenerProvider;
 * use KaririCode\EventDispatcher\Integration\ConfiguratorBridge;
 * use Psr\Container\ContainerInterface;
 *
 * final class OrderPlaced
 * {
 *     public function __construct(public string $orderId) {}
 * }
 *
 * $container = new class implements ContainerInterface {
 *     public function has(string $id): bool { return $id === 'mailer'; }
 *     public function get(string $id): object
 *     {
 *         return new class {
 *             public static array $sent = [];
 *             public function send(object $event): void { self::$sent[] = $event->orderId; }
 *         };
 *     }
 * };
 * $provider = new ListenerProvider();
 *
 * $count = (new ConfiguratorBridge($provider, $container))->registerFromConfig([
 *     'listeners' => [OrderPlaced::class => [['service' => 'mailer', 'method' => 'send']]],
 * ]);
 * (new EventDispatcher($provider))->dispatch(new OrderPlaced('A-1001'));
 *
 * assert($count === 1 && $container->get('mailer')::$sent === ['A-1001']);
 * ```
 *
 * References: ADR-005; Spec V4.3.3 §28 (Fail Fast), §31; PSR-11. ARFA 1.3
 * P4: the configuration is plain data.
 *
 * @see https://www.php-fig.org/psr/psr-11/
 *
 * @api
 */
final readonly class ConfiguratorBridge
{
    private InstanceResolver $instances;

    private BindingLedger $ledger;

    public function __construct(
        private ListenerProvider $provider,
        private ?ContainerInterface $container = null,
        private SubscriberBinder $binder = new SubscriberBinder(),
        private bool $refuseRepeats = false,
    ) {
        $this->instances = new InstanceResolver($container);
        $this->ledger = new BindingLedger();
    }

    /**
     * @param array<mixed> $config
     *
     * @return int number of listeners registered
     *
     * @throws ProviderException        on a malformed configuration entry or, with $refuseRepeats, a binding already registered
     * @throws InvalidListenerException on unknown classes or non-callable methods
     */
    public function registerFromConfig(array $config): int
    {
        $listeners = $config['listeners'] ?? [];
        $subscribers = $config['subscribers'] ?? [];

        if (!is_array($listeners)) {
            throw ProviderException::listenersNotAnArray();
        }
        if (!is_array($subscribers)) {
            throw ProviderException::subscribersNotAList();
        }

        // Every entry is checked and built before the first registration, so a bad one registers nothing.
        $plan = [...$this->planListeners($listeners), ...$this->planSubscribers($subscribers)];
        if ($this->refuseRepeats) {
            $this->guardAgainstRepeats($plan);
        }
        $this->commit($plan);

        return count($plan);
    }

    /**
     * @param array<mixed> $listeners
     *
     * @return list<array{event: string, listener: callable, priority: int, key: string, path: string}>
     */
    private function planListeners(array $listeners): array
    {
        $plan = [];

        foreach (array_keys($listeners) as $eventName) {
            array_push($plan, ...$this->planBindings($eventName, $listeners[$eventName]));
        }

        return $plan;
    }

    /** @return list<array{event: string, listener: callable, priority: int, key: string, path: string}> */
    private function planBindings(int|string $eventName, mixed $bindings): array
    {
        if (!is_string($eventName) || !is_array($bindings)) {
            throw ProviderException::bindingsNotAList("listeners.{$eventName}");
        }

        $plan = [];

        foreach (array_keys($bindings) as $index) {
            $plan[] = $this->planBinding(eventName: $eventName, path: "listeners.{$eventName}.{$index}", binding: $bindings[$index]);
        }

        return $plan;
    }

    /** @return array{event: string, listener: callable, priority: int, key: string, path: string} */
    private function planBinding(string $eventName, string $path, mixed $binding): array
    {
        $serviceId = is_array($binding) ? ($binding['service'] ?? null) : null;
        $method = is_array($binding) ? ($binding['method'] ?? '__invoke') : null;
        $priority = is_array($binding) ? ($binding['priority'] ?? 0) : null;

        if (!is_string($serviceId) || !is_string($method) || !is_int($priority)) {
            throw ProviderException::bindingMalformed($path);
        }

        $listener = $this->listener($serviceId, $method);

        return ['event' => $eventName, 'listener' => $listener, 'priority' => $priority, 'key' => "{$eventName} {$serviceId}::{$method}", 'path' => $path];
    }

    /**
     * @param array<mixed> $subscribers
     *
     * @return list<array{event: string, listener: callable, priority: int, key: string, path: string}>
     */
    private function planSubscribers(array $subscribers): array
    {
        $plan = [];

        foreach ($subscribers as $index => $subscriberClass) {
            if (!is_string($subscriberClass)) {
                throw ProviderException::subscriberNotAClassName("subscribers.{$index}");
            }

            $subscriber = $this->instances->resolve($subscriberClass);

            if (!$subscriber instanceof EventSubscriber) {
                throw InvalidListenerException::notASubscriber($subscriberClass);
            }

            foreach ($this->binder->bindings($subscriber) as [$eventName, $method, $listener, $priority]) {
                $plan[] = ['event' => $eventName, 'listener' => $listener, 'priority' => $priority, 'key' => "{$eventName} {$subscriberClass}::{$method}", 'path' => "subscribers.{$index}"];
            }
        }

        return $plan;
    }

    /**
     * Refuses a binding listed twice, or registered by an earlier call, before anything is registered.
     *
     * @param list<array{event: string, listener: callable, priority: int, key: string, path: string}> $plan
     */
    private function guardAgainstRepeats(array $plan): void
    {
        $seen = [];

        foreach ($plan as $entry) {
            if (isset($seen[$entry['key']]) || $this->ledger->has($entry['key'])) {
                throw ProviderException::bindingRepeated($entry['path']);
            }

            $seen[$entry['key']] = true;
        }
    }

    /**
     * Registers the plan; if the provider fails midway, the listeners it took are removed again.
     *
     * @param list<array{event: string, listener: callable, priority: int, key: string, path: string}> $plan
     */
    private function commit(array $plan): void
    {
        $done = [];

        try {
            foreach ($plan as $entry) {
                if (is_array($entry['listener']) && $this->ledger->has($entry['key'])) {
                    // remove() drops every registration of a callable; as its own closure, this one leaves the earlier call's in place.
                    $entry['listener'] = $entry['listener'](...);
                }
                $this->provider->listen(eventName: $entry['event'], listener: $entry['listener'], priority: $entry['priority']);
                $done[] = $entry;
            }
        } catch (\Throwable $failure) {
            foreach (array_reverse($done) as $entry) {
                $this->provider->remove($entry['event'], $entry['listener']);
            }

            throw $failure;
        }

        foreach ($plan as $entry) {
            $this->ledger->add($entry['key']);
        }
    }

    private function listener(string $serviceId, string $method): callable
    {
        if ($this->container !== null) {
            return new LazyListener(container: $this->container, serviceId: $serviceId, method: $method);
        }

        $instance = $this->instances->resolve($serviceId);
        $listener = $method === '__invoke' ? $instance : [$instance, $method];

        if (!is_callable($listener)) {
            throw InvalidListenerException::invalidMethod($serviceId, $method);
        }

        return $listener;
    }
}
