<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Integration;

use KaririCode\EventDispatcher\Attribute\EventListener;
use KaririCode\EventDispatcher\Attribute\OnEvent;
use KaririCode\EventDispatcher\Contract\EventSubscriber;
use KaririCode\EventDispatcher\Contract\ListenerProvider;
use KaririCode\EventDispatcher\Core\InstanceResolver;
use KaririCode\EventDispatcher\Core\SubscriberBinder;
use KaririCode\EventDispatcher\Exception\InvalidListenerException;
use Psr\Container\ContainerInterface;

/**
 * Registers the listeners found in a list of discovered classes:
 * #[EventListener] classes, #[OnEvent] methods and EventSubscriber
 * implementations.
 *
 * Takes the class names produced by a scanner such as
 * kariricode/class-discovery. One instance is created per class and shared
 * by all its bindings, so listener methods of a class see the same object
 * state. Interfaces and traits are ignored; abstract subscribers are
 * skipped.
 *
 * Preconditions: the classes can be built without arguments or by the
 * container; the provider supports registration.
 *
 * Thread-safety: stateless; registration mutates the provider.
 *
 * Side effects: builds the listener instances and registers them. An
 * unknown class throws InvalidListenerException (ED_8115), a target that
 * cannot be called ED_8114.
 *
 * Example:
 *
 * ```php
 * use KaririCode\EventDispatcher\Contract\EventSubscriber;
 * use KaririCode\EventDispatcher\Core\ListenerProvider;
 * use KaririCode\EventDispatcher\Integration\ClassDiscoveryBridge;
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
 * $count = (new ClassDiscoveryBridge($provider))->registerFromClasses([OrderSubscriber::class]);
 *
 * assert($count === 2);
 * ```
 *
 * References: ADR-005; Spec V4.3.3 §28 (Fail Fast), §31. ARFA 1.3 P4:
 * bindings are read from PHP attributes only.
 *
 * @see https://www.php.net/manual/en/language.attributes.php
 *
 * @api
 */
final readonly class ClassDiscoveryBridge
{
    private InstanceResolver $instances;

    public function __construct(
        private ListenerProvider $provider,
        ?ContainerInterface $container = null,
        private SubscriberBinder $binder = new SubscriberBinder(),
    ) {
        $this->instances = new InstanceResolver($container);
    }

    /**
     * @param list<string> $classNames
     *
     * @return int number of listeners registered
     *
     * @throws InvalidListenerException on unknown classes or non-callable targets
     */
    public function registerFromClasses(array $classNames): int
    {
        $registered = 0;

        foreach ($classNames as $className) {
            $registered += $this->processClass($className);
        }

        return $registered;
    }

    private function processClass(string $className): int
    {
        if (interface_exists($className) || trait_exists($className)) {
            return 0;
        }

        if (!class_exists($className)) {
            throw InvalidListenerException::classNotFound($className);
        }

        $reflection = new \ReflectionClass($className);
        $instance = null;
        // One instance per class, created on first use and shared by its bindings.
        $resolve = function () use (&$instance, $className): object {
            return $instance ??= $this->instances->resolve($className);
        };

        return $this->bindSubscriber($reflection, $resolve)
            + $this->bindClassAttributes($reflection, $resolve)
            + $this->bindMethodAttributes($reflection, $resolve);
    }

    /**
     * @param \ReflectionClass<object> $reflection
     * @param \Closure(): object        $resolve
     */
    private function bindSubscriber(\ReflectionClass $reflection, \Closure $resolve): int
    {
        if (!$reflection->implementsInterface(EventSubscriber::class) || !$reflection->isInstantiable()) {
            return 0;
        }

        $instance = $resolve();

        if (!$instance instanceof EventSubscriber) {
            throw InvalidListenerException::notASubscriber($reflection->getName());
        }

        return $this->binder->bind($instance, $this->provider);
    }

    /**
     * @param \ReflectionClass<object> $reflection
     * @param \Closure(): object        $resolve
     */
    private function bindClassAttributes(\ReflectionClass $reflection, \Closure $resolve): int
    {
        $registered = 0;

        foreach ($reflection->getAttributes(EventListener::class) as $attribute) {
            $binding = $attribute->newInstance();
            $listener = $this->callable($resolve(), $binding->method ?? '__invoke');

            $this->provider->listen(eventName: $binding->event, listener: $listener, priority: $binding->priority);
            ++$registered;
        }

        return $registered;
    }

    /**
     * @param \ReflectionClass<object> $reflection
     * @param \Closure(): object        $resolve
     */
    private function bindMethodAttributes(\ReflectionClass $reflection, \Closure $resolve): int
    {
        $registered = 0;

        foreach ($reflection->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            foreach ($method->getAttributes(OnEvent::class) as $attribute) {
                $binding = $attribute->newInstance();

                $listener = $this->callable($resolve(), $method->getName());

                $this->provider->listen(eventName: $binding->event, listener: $listener, priority: $binding->priority);
                ++$registered;
            }
        }

        return $registered;
    }

    private function callable(object $instance, string $method): callable
    {
        $listener = $method === '__invoke' ? $instance : [$instance, $method];

        if (!is_callable($listener)) {
            throw InvalidListenerException::invalidMethod($instance::class, $method);
        }

        return $listener;
    }
}
