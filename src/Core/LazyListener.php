<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Core;

use KaririCode\EventDispatcher\Contract\NamedListener;
use KaririCode\EventDispatcher\Exception\InvalidListenerException;
use KaririCode\EventDispatcher\Exception\ProviderException;
use Psr\Container\ContainerInterface;

/**
 * Listener that resolves its service from a PSR-11 container on first use.
 *
 * Registering LazyListener instead of an instance defers construction of
 * the listener service until an event actually reaches it. Its identity
 * is "serviceId::method", so per-listener middleware sees the real
 * service rather than an anonymous wrapper closure.
 *
 * ARFA 1.3 P4. Spec V4.0 Type Taxonomy: Value Object (immutable,
 * invokable).
 *
 * @see https://www.php-fig.org/psr/psr-11/
 *
 * @package KaririCode\EventDispatcher\Core
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @license MIT
 * @since   4.1.0
 */
final readonly class LazyListener implements NamedListener
{
    public string $listenerName;

    public function __construct(
        private ContainerInterface $container,
        private string $serviceId,
        private string $method = '__invoke',
    ) {
        $this->listenerName = $serviceId . '::' . $method;
    }

    public function __invoke(object $event): void
    {
        try {
            /** @var mixed $service PSR-11 get() returns mixed; checked below. */
            $service = $this->container->get($this->serviceId);
        } catch (\Throwable $e) {
            throw ProviderException::resolutionFailed($this->serviceId, $e);
        }

        $listener = [$service, $this->method];

        if (!is_callable($listener)) {
            throw InvalidListenerException::invalidMethod($this->serviceId, $this->method);
        }

        $listener($event);
    }
}
