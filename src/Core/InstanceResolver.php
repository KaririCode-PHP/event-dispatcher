<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Core;

use KaririCode\EventDispatcher\Exception\InvalidListenerException;
use KaririCode\EventDispatcher\Exception\ProviderException;
use Psr\Container\ContainerInterface;

/**
 * Obtains listener instances for the discovery and configuration bridges.
 *
 * Prefers the PSR-11 container when it knows the class; otherwise
 * instantiates the class with a no-argument constructor. Unknown class
 * names fail fast with InvalidListenerException (code 8115) instead of
 * being skipped.
 *
 * ARFA 1.3 P4 (Protocol Agnosticism). Spec V4.0: stateless service,
 * single implementation shared by both bridges (DRY).
 *
 * @see https://www.php-fig.org/psr/psr-11/
 *
 * @package KaririCode\EventDispatcher\Core
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @license MIT
 * @since   4.1.0
 */
final readonly class InstanceResolver
{
    public function __construct(
        private ?ContainerInterface $container = null,
    ) {
    }

    public function resolve(string $className): object
    {
        if ($this->container !== null && $this->container->has($className)) {
            try {
                /** @var mixed $service PSR-11 get() returns mixed; checked below. */
                $service = $this->container->get($className);
            } catch (\Throwable $e) {
                throw ProviderException::resolutionFailed($className, $e);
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
