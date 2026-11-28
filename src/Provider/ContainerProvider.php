<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Provider;

use KaririCode\EventDispatcher\Core\EventTypeResolver;
use KaririCode\EventDispatcher\Exception\InvalidListenerException;
use KaririCode\EventDispatcher\Exception\ProviderException;
use Psr\Container\ContainerInterface;
use Psr\EventDispatcher\ListenerProviderInterface;

/**
 * Listener provider that resolves listener services lazily from PSR-11.
 *
 * Bindings map a type name to a service id (and optional method). The
 * service is fetched only when an event of that type — or of a subtype
 * or implementing class, per PSR-14 — is dispatched. Listeners are
 * yielded highest priority first, FIFO on ties.
 *
 * Container failures surface as ProviderException (code 8121); a
 * resolved service that is not callable with the bound method raises
 * InvalidListenerException (code 8114) instead of a TypeError later.
 *
 * ARFA 1.3 P4 (Protocol Agnosticism). Spec V4.0 Type Taxonomy: Entity.
 *
 * @see https://www.php-fig.org/psr/psr-11/
 * @see https://www.php-fig.org/psr/psr-14/#listener-provider
 *
 * @package KaririCode\EventDispatcher\Provider
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @license MIT
 * @since   4.0.0
 */
final class ContainerProvider implements ListenerProviderInterface
{
    /** @var array<string, list<array{string, ?string, int, int}>> type → [serviceId, method, priority, sequence] */
    private array $bindings = [];

    private int $sequence = 0;

    public function __construct(
        private readonly ContainerInterface $container,
        private readonly EventTypeResolver $typeResolver = new EventTypeResolver(),
    ) {
    }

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
            static fn (array $a, array $b): int => [$b[2], $a[3]] <=> [$a[2], $b[3]],
        );

        foreach ($candidates as [$serviceId, $method]) {
            yield $this->resolve($serviceId, $method);
        }
    }

    private function resolve(string $serviceId, ?string $method): callable
    {
        try {
            /** @var mixed $service PSR-11 get() returns mixed; checked below. */
            $service = $this->container->get($serviceId);
        } catch (\Throwable $e) {
            throw ProviderException::resolutionFailed($serviceId, $e);
        }

        $listener = $method === null ? $service : [$service, $method];

        if (!is_callable($listener)) {
            throw InvalidListenerException::invalidMethod($serviceId, $method ?? '__invoke');
        }

        return $listener;
    }
}
