<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Provider;

use KaririCode\EventDispatcher\Exception\InvalidListenerException;
use Psr\EventDispatcher\ListenerProviderInterface;

/**
 * Chains several PSR-14 listener providers, yielding their listeners
 * provider by provider, in the order the providers were added.
 *
 * Priorities are not merged across providers: a PSR-14 provider returns
 * plain callables, so a priority from one cannot be compared with
 * another's. Put the provider whose listeners must run first at the front.
 *
 * Preconditions: none.
 *
 * Thread-safety: addProvider() mutates the chain; compose it at bootstrap.
 *
 * Side effects: none; listeners are yielded lazily. A provider that yields
 * a non-callable throws InvalidListenerException (ED_8110).
 *
 * Example:
 *
 *     $provider = new AggregateProvider($exact, $wildcards);
 *
 * References: ADR-003; Spec V4.3.3 §5.3. ARFA 1.3 P4: any PSR-14 provider
 * composes.
 *
 * @see https://www.php-fig.org/psr/psr-14/#listener-provider
 *
 * @api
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
            /** @var mixed $listener Psalm reports MixedAssignment for any mixed value, even one narrowed next; PSR-14 types the listeners as iterable, and each is checked before use (E-077). */
            foreach ($provider->getListenersForEvent($event) as $listener) {
                if (!is_callable($listener)) {
                    throw InvalidListenerException::notCallable($listener);
                }

                yield $listener;
            }
        }
    }
}
