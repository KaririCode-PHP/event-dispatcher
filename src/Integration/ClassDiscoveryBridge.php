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
 * Registers the listeners found in a list of discovered classes.
 *
 * Takes the class names produced by a scanner (e.g.
 * kariricode/class-discovery) and registers:
 *   - #[EventListener] on a class → the instance (via __invoke) or the
 *     named method;
 *   - #[OnEvent] on a public method → that method;
 *   - concrete classes implementing EventSubscriber → the bindings from
 *     getSubscribedEvents() (no marker attribute needed).
 *
 * One instance is created per class and shared by all of its bindings,
 * so listener methods of the same class see the same object state
 * (before 4.1.0 each attribute got its own instance). Interfaces and
 * traits in the list are ignored, abstract subscribers are skipped;
 * unknown names and non-callable targets fail fast instead of being
 * skipped.
 *
 * ARFA 1.3 P4 (Protocol Agnosticism). Spec V4.0: Fail Fast.
 *
 * @see https://www.php.net/manual/en/language.attributes.php
 *
 * @package KaririCode\EventDispatcher\Integration
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @license MIT
 * @since   4.0.0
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

            $this->provider->listen($binding->event, $listener, $binding->priority);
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

                $this->provider->listen($binding->event, $this->callable($resolve(), $method->getName()), $binding->priority);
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
