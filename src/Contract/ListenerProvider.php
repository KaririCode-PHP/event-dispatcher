<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Contract;

use Psr\EventDispatcher\ListenerProviderInterface;

/**
 * PSR-14 listener provider that also registers listeners and reports how
 * many it holds: the registration side PSR-14 leaves out.
 *
 * Preconditions: implementations return listeners by descending priority,
 * first-registered first among equals, and include the listeners of the
 * event's parent classes and interfaces (PSR-14).
 *
 * Thread-safety: registration mutates the provider; register at bootstrap,
 * before dispatching from several workers.
 *
 * Side effects: listen() stores the listener.
 *
 * Example:
 *
 * ```php
 * final class OrderPlaced
 * {
 *     public function __construct(public string $orderId) {}
 * }
 *
 * use KaririCode\EventDispatcher\Contract\ListenerProvider;
 * use KaririCode\EventDispatcher\Core\ListenerProvider as Registry;
 *
 * $register = static function (ListenerProvider $provider): void {
 *     $provider->listen(OrderPlaced::class, static fn (OrderPlaced $event) => null, priority: 10);
 * };
 * $provider = new Registry();
 * $register($provider);
 *
 * assert($provider->listenerCount(OrderPlaced::class) === 1);
 * $provider->clear(OrderPlaced::class);
 * assert($provider->listenerCount() === 0);
 * ```
 *
 * References: ADR-001; SPEC-001; Spec V4.3.3 §16.3, §18. ARFA 1.3 P4:
 * event types are matched through the PHP type system only.
 *
 * @see https://www.php-fig.org/psr/psr-14/#listener-provider
 *
 * @api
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
