<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Core;

use KaririCode\EventDispatcher\Contract\NamedListener;
use KaririCode\EventDispatcher\Exception\InvalidListenerException;
use KaririCode\EventDispatcher\Exception\ListenerResolutionException;
use Psr\Container\ContainerInterface;

/**
 * Listener that fetches its service from a PSR-11 container on the first
 * event that reaches it, so unused listeners are never built.
 *
 * Its identity is "serviceId::method", so per-listener middleware sees the
 * real service rather than a wrapper.
 *
 * Preconditions: the container provides the service id; the method is a
 * public method of the service.
 *
 * Thread-safety: holds no state of its own; the container decides whether
 * the service is shared.
 *
 * Side effects: asks the container for the service on every invocation. A
 * failing container throws ListenerResolutionException (ED_8121), a method
 * that cannot be called InvalidListenerException (ED_8114).
 *
 * Example:
 *
 * ```php
 * use KaririCode\EventDispatcher\Core\LazyListener;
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
 *
 * $listener = new LazyListener($container, 'mailer', 'send');   // nothing is built yet
 *
 * assert($listener->listenerName === 'mailer::send');
 * $listener(new OrderPlaced('A-1001'));
 * assert($container->get('mailer')::$sent === ['A-1001']);
 * ```
 *
 * References: ADR-005, ADR-008; Spec V4.3.3 §5.2, §31; PSR-11. ARFA 1.3
 * P4: the container is reached through PSR-11 only.
 *
 * @see https://www.php-fig.org/psr/psr-11/
 *
 * @api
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
            /** @var mixed $service Psalm reports MixedAssignment for any mixed value, even one narrowed next; PSR-11 get() returns mixed, checked below (E-077). */
            $service = $this->container->get($this->serviceId);
        } catch (\Throwable $e) {
            throw ListenerResolutionException::resolutionFailed($this->serviceId, $e);
        }

        $listener = [$service, $this->method];

        if (!is_callable($listener)) {
            throw InvalidListenerException::invalidMethod($this->serviceId, $this->method);
        }

        $listener($event);
    }
}
