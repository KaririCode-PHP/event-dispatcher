<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Provider;

use KaririCode\EventDispatcher\Exception\InvalidListenerException;
use Psr\EventDispatcher\ListenerProviderInterface;

/**
 * Chains several PSR-14 listener providers.
 *
 * Listeners are yielded provider by provider, in the order providers
 * were added, each keeping its own internal order. Priorities are NOT
 * merged across providers: PSR-14 providers return plain callables, so
 * a priority from one provider cannot be compared with another's. Put
 * the provider whose listeners must run first at the front.
 *
 * ARFA 1.3 P2 (Reactive Flow Composition). Spec V4.0 Type Taxonomy:
 * Entity.
 *
 * @see https://www.php-fig.org/psr/psr-14/#listener-provider
 *
 * @package KaririCode\EventDispatcher\Provider
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @license MIT
 * @since   4.0.0
 */
final class AggregateProvider implements ListenerProviderInterface
{
    /** @var list<ListenerProviderInterface> */
    private array $providers;

    public function __construct(ListenerProviderInterface ...$providers)
    {
        $this->providers = array_values($providers);
    }

    public function addProvider(ListenerProviderInterface $provider): void
    {
        $this->providers[] = $provider;
    }

    /**
     * @return iterable<int, callable>
     */
    public function getListenersForEvent(object $event): iterable
    {
        foreach ($this->providers as $provider) {
            /** @var mixed $listener PSR-14 types the listeners as iterable[callable]; each is checked before use. */
            foreach ($provider->getListenersForEvent($event) as $listener) {
                if (!is_callable($listener)) {
                    throw InvalidListenerException::notCallable($listener);
                }

                yield $listener;
            }
        }
    }
}
