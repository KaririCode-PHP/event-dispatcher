<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Contract;

use Psr\EventDispatcher\ListenerProviderInterface;

/**
 * Extended listener provider with priority, removal, and introspection.
 *
 * Extends PSR-14's ListenerProviderInterface with registration and
 * management capabilities. PSR-14 deliberately left registration out
 * of scope; this interface fills that gap for framework-level usage.
 *
 * Implementations MUST return listeners ordered by descending priority
 * (highest weight first), with FIFO order among equal priorities, and
 * MUST include listeners registered for the event's parent classes and
 * interfaces (PSR-14 parent-type rule).
 *
 * ARFA 1.3 P4 (Protocol Agnosticism). Spec V4.0: contract without the
 * Interface suffix.
 *
 * @see https://www.php-fig.org/psr/psr-14/#listener-provider
 *
 * @package KaririCode\EventDispatcher\Contract
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @license MIT
 * @since   4.0.0
 */
interface ListenerProvider extends ListenerProviderInterface
{
    /**
     * Registers a listener for a specific event type.
     *
     * @param string   $eventName FQCN of the event class
     * @param callable $listener  Any PHP callable accepting the event as sole parameter
     * @param int      $priority  Higher values execute first (default 0)
     */
    public function listen(string $eventName, callable $listener, int $priority = 0): void;

    /**
     * Removes a previously registered listener.
     *
     * @return bool True if the listener was found and removed
     */
    public function remove(string $eventName, callable $listener): bool;

    /**
     * Returns the count of listeners registered for a given event type.
     *
     * When $eventName is null, returns the total count across all events.
     */
    public function listenerCount(?string $eventName = null): int;

    /**
     * Removes all listeners, optionally scoped to a specific event type.
     */
    public function clear(?string $eventName = null): void;
}
