<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Core;

use KaririCode\EventDispatcher\Exception\InvalidListenerException;
use KaririCode\EventDispatcher\Exception\ListenerResolutionException;
use Psr\Container\ContainerInterface;

/**
 * Obtains listener instances for the discovery and configuration bridges:
 * from the PSR-11 container when it knows the class, otherwise by
 * constructing the class without arguments.
 *
 * Preconditions: a class the container does not know has a constructor
 * without required arguments.
 *
 * Thread-safety: stateless; the container keeps its own state.
 *
 * Side effects: may build services through the container. An unknown class
 * throws InvalidListenerException (ED_8115), a failing container
 * ListenerResolutionException (ED_8121), and a container answer that is
 * not an object InvalidListenerException (ED_8110).
 *
 * Example:
 *
 * ```php
 * use KaririCode\EventDispatcher\Core\InstanceResolver;
 *
 * final class ReceiptPrinter {}
 *
 * $listener = (new InstanceResolver())->resolve(ReceiptPrinter::class);   // no container: new
 *
 * assert($listener::class === ReceiptPrinter::class);
 * ```
 *
 * References: ADR-005; Spec V4.3.3 §8.4, §31; PSR-11. ARFA 1.3 P4: the
 * container is reached through PSR-11 only.
 *
 * @see https://www.php-fig.org/psr/psr-11/
 *
 * @api
 */
final readonly class InstanceResolver
{
    public function __construct(
        private ?ContainerInterface $container = null,
    ) {}

    public function resolve(string $className): object
    {
        if ($this->container !== null && $this->container->has($className)) {
            try {
                $service = $this->container->get($className);
            } catch (\Throwable $e) {
                throw ListenerResolutionException::resolutionFailed($className, $e);
            }

            if (!is_object($service)) {
                throw InvalidListenerException::notCallable($service);
            }

            return $service;
        }

        if (!class_exists($className)) {
            throw InvalidListenerException::classNotFound($className);
        }

        return new \ReflectionClass($className)->newInstance();
    }
}
