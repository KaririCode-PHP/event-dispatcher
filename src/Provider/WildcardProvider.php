<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Provider;

use KaririCode\EventDispatcher\Core\EventTypeResolver;
use KaririCode\EventDispatcher\Exception\ProviderException;
use Psr\EventDispatcher\ListenerProviderInterface;

/**
 * Listener provider matching type-name prefixes (`App\Event\User\*`).
 *
 * A pattern is a type-name prefix followed by one trailing `*`; a lone
 * `*` matches every event. The prefix is tested against every type of
 * the event — class, parents and interfaces — so a subclass defined in
 * another namespace still reaches listeners of its parent's namespace,
 * as PSR-14 requires for parent types. Each listener is yielded at most
 * once per event, highest priority first, FIFO on ties.
 *
 * Compose with an exact-match provider through AggregateProvider.
 *
 * ARFA 1.3 P4 (Protocol Agnosticism). Spec V4.0 Type Taxonomy: Entity.
 *
 * @see https://www.php-fig.org/psr/psr-14/#listener-provider
 *
 * @package KaririCode\EventDispatcher\Provider
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @license MIT
 * @since   4.0.0
 */
final class WildcardProvider implements ListenerProviderInterface
{
    /** @var list<array{string, callable, int}> [prefix, listener, priority] */
    private array $wildcardListeners = [];

    public function __construct(
        private readonly EventTypeResolver $typeResolver = new EventTypeResolver(),
    ) {
    }

    /**
     * @throws ProviderException when the pattern is not "prefix*"
     */
    public function listen(string $pattern, callable $listener, int $priority = 0): void
    {
        if (!str_ends_with($pattern, '*') || substr_count($pattern, '*') !== 1) {
            throw ProviderException::invalidPattern($pattern);
        }

        $this->wildcardListeners[] = [substr($pattern, 0, -1), $listener, $priority];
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
            static fn (array $a, array $b): int => [$b[1], $a[2]] <=> [$a[1], $b[2]],
        );

        foreach ($matched as [$listener]) {
            yield $listener;
        }
    }
}
