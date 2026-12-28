<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Contract;

/**
 * Listener that states its own stable identity, so per-listener middleware
 * keys its state by the wrapped service and not by the wrapper.
 *
 * Preconditions: the name is stable for the lifetime of the process.
 *
 * Thread-safety: implementations expose an immutable name.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\EventDispatcher\Contract\NamedListener;
 * use KaririCode\EventDispatcher\Core\ListenerNameResolver;
 *
 * $listener = new class implements NamedListener {
 *     public string $listenerName = 'mailer.receipt';
 *     public function __invoke(object $event): void {}
 * };
 *
 * assert((new ListenerNameResolver())->resolve($listener) === 'mailer.receipt');
 * ```
 *
 * References: ADR-008; Spec V4.3.3 §11 (an interface property instead of a
 * getter). ARFA 1.3 P5: stable identities keep metrics and traces
 * attributable.
 *
 * @see https://wiki.php.net/rfc/property-hooks
 *
 * @api
 */
interface NamedListener
{
    public string $listenerName { get; }
}
