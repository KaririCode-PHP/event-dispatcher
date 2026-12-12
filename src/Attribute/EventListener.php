<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Attribute;

/**
 * Listener binding on a class, read by ClassDiscoveryBridge: the class, or
 * one of its public methods, listens to one event type.
 *
 * Without `method` the class itself is the listener and defines __invoke();
 * with `method`, that public method is registered. The attribute repeats,
 * one binding per event type.
 *
 * Preconditions: the class can be built without arguments or by the
 * container given to the bridge; `method`, when set, names a public method.
 *
 * Thread-safety: an immutable value.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     #[EventListener(OrderPlaced::class, priority: 100)]
 *     final class SendOrderConfirmation
 *     {
 *         public function __invoke(OrderPlaced $event): void {}
 *     }
 *
 * References: ADR-005; Spec V4.3.3 §5.2, §30. ARFA 1.3 P4: bindings are
 * plain PHP metadata, independent of transport.
 *
 * @see https://www.php.net/manual/en/language.attributes.php
 *
 * @api
 */
#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::IS_REPEATABLE)]
final readonly class EventListener
{
    /**
     * @param class-string $event    FQCN of the event to listen for
     * @param int          $priority Higher values execute first (default 0)
     * @param string|null  $method   Method name; null defaults to __invoke
     */
    public function __construct(
        public string $event,
        public int $priority = 0,
        public ?string $method = null,
    ) {}
}
