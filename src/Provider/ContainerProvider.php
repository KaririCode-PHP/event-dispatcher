<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Provider;

use KaririCode\EventDispatcher\Core\EventTypeResolver;
use KaririCode\EventDispatcher\Exception\InvalidListenerException;
use KaririCode\EventDispatcher\Exception\ListenerResolutionException;
use KaririCode\EventDispatcher\Exception\ProviderException;
use Psr\Container\ContainerInterface;
use Psr\EventDispatcher\ListenerProviderInterface;

/**
 * Listener provider whose listeners are PSR-11 services, fetched only when
 * an event of their type, a subtype or an implementing class is dispatched.
 *
 * Bindings map a type name to a service id and an optional method;
 * listeners come highest priority first, in registration order among
 * equals.
 *
 * Preconditions: the container provides the bound services.
 *
 * Thread-safety: listen() mutates the bindings; bind at bootstrap.
 *
 * Side effects: fetches services from the container while dispatching. A
 * failing container throws ListenerResolutionException (ED_8121), a
 * service that cannot be called with the bound method
 * InvalidListenerException (ED_8114).
 *
 * Example:
 *
 * ```php
 * use KaririCode\EventDispatcher\Core\EventDispatcher;
 * use KaririCode\EventDispatcher\Provider\ContainerProvider;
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
 * $provider = new ContainerProvider($container);
 * $provider->listen(OrderPlaced::class, 'mailer', 'send', priority: 10);
 *
 * (new EventDispatcher($provider))->dispatch(new OrderPlaced('A-1001'));
 *
 * assert($container->get('mailer')::$sent === ['A-1001']);
 * ```
 *
 * References: ADR-003, ADR-005; Spec V4.3.3 §31; PSR-11. ARFA 1.3 P4: the
 * container is reached through PSR-11 only.
 *
 * @see https://www.php-fig.org/psr/psr-11/
 * @see https://www.php-fig.org/psr/psr-14/#listener-provider
 *
 * @api
 */
final class ContainerProvider implements ListenerProviderInterface
{
    /** @var array<string, list<array{string, ?string, int, int}>> type → [serviceId, method, priority, sequence] */
    private array $bindings = [];

    private int $sequence = 0;

    public function __construct(
        private readonly ContainerInterface $container,
        private readonly EventTypeResolver $typeResolver = new EventTypeResolver(),
    ) {}

    /**
     * @param string      $eventName type name (class or interface)
     * @param string      $serviceId container id of the listener service
     * @param string|null $method    method to call; null invokes the service itself
     */
    public function listen(
        string $eventName,
        string $serviceId,
        ?string $method = null,
        int $priority = 0,
    ): void {
        $this->bindings[$eventName][] = [$serviceId, $method, $priority, $this->sequence++];
    }

    /**
     * @return iterable<int, callable>
     */
    public function getListenersForEvent(object $event): iterable
    {
        $candidates = [];

        foreach ($this->typeResolver->resolve($event) as $type) {
            foreach ($this->bindings[$type] ?? [] as $binding) {
                $candidates[] = $binding;
            }
        }

        usort(
            $candidates,
            static fn(array $a, array $b): int => [$b[2], $a[3]] <=> [$a[2], $b[3]],
        );

        foreach ($candidates as [$serviceId, $method]) {
            yield $this->resolve($serviceId, $method);
        }
    }

    private function resolve(string $serviceId, ?string $method): callable
    {
        try {
            /** @var mixed $service Psalm reports MixedAssignment for any mixed value, even one narrowed next; PSR-11 get() returns mixed, checked below (E-077). */
            $service = $this->container->get($serviceId);
        } catch (\Throwable $e) {
            throw ListenerResolutionException::resolutionFailed($serviceId, $e);
        }

        $listener = $method === null ? $service : [$service, $method];

        if (!is_callable($listener)) {
            throw InvalidListenerException::invalidMethod($serviceId, $method ?? '__invoke');
        }

        return $listener;
    }
}
