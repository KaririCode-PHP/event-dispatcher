<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Provider;

use KaririCode\EventDispatcher\Core\EventTypeResolver;
use KaririCode\EventDispatcher\Exception\ProviderException;
use Psr\EventDispatcher\ListenerProviderInterface;

/**
 * Listener provider that matches type-name prefixes, such as
 * `App\Event\User\*`, against every type of the event.
 *
 * A pattern is a prefix followed by one trailing `*`; a lone `*` matches
 * every event. The prefix is tested against the class, its parents and its
 * interfaces, so a subclass in another namespace still reaches the
 * listeners of its parent's namespace. Each listener is yielded at most once
 * per event, highest priority first. Compose it with an exact-match
 * provider through AggregateProvider.
 *
 * Preconditions: a pattern with exactly one `*`, at the end
 * (ProviderException ED_8122).
 *
 * Thread-safety: listen() mutates the provider; register at bootstrap.
 *
 * Side effects: listen() stores the pattern and listener.
 *
 * Example:
 *
 * ```php
 * use KaririCode\EventDispatcher\Provider\WildcardProvider;
 *
 * final class UserRenamed {}
 * final class OrderPlaced {}
 *
 * $wildcards = new WildcardProvider();
 * $wildcards->listen('User*', 'spl_object_id');
 *
 * assert(iterator_to_array($wildcards->getListenersForEvent(new UserRenamed())) !== []);
 * assert(iterator_to_array($wildcards->getListenersForEvent(new OrderPlaced())) === []);
 * ```
 *
 * References: ADR-003; Spec V4.3.3 §5.3. ARFA 1.3 P4: matching depends only
 * on type names.
 *
 * @see https://www.php-fig.org/psr/psr-14/#listener-provider
 *
 * @api
 */
final class WildcardProvider implements ListenerProviderInterface
{
    /** @var list<array{string, callable, int}> [prefix, listener, priority] */
    private array $wildcardListeners = [];

    public function __construct(
        private readonly EventTypeResolver $typeResolver = new EventTypeResolver(),
    ) {}

    /**
     * @throws ProviderException when the pattern is not "prefix*"
     */
    public function listen(string $pattern, callable $listener, int $priority = 0): void
    {
        if (!str_ends_with($pattern, '*') || substr_count($pattern, '*') !== 1) {
            throw ProviderException::invalidPattern();
        }

        $this->wildcardListeners[] = [substr(string: $pattern, offset: 0, length: -1), $listener, $priority];
    }

    /**
     * @return iterable<int, callable>
     */
    public function getListenersForEvent(object $event): iterable
    {
        $types = $this->typeResolver->resolve($event);
        $matched = [];

        foreach ($this->wildcardListeners as $sequence => [$prefix, $listener, $priority]) {
            foreach ($types as $type) {
                if (str_starts_with($type, $prefix)) {
                    $matched[] = [$listener, $priority, $sequence];

                    break;
                }
            }
        }

        usort(
            $matched,
            static fn(array $a, array $b): int => [$b[1], $a[2]] <=> [$a[1], $b[2]],
        );

        foreach ($matched as [$listener]) {
            yield $listener;
        }
    }
}
