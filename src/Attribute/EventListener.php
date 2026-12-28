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
 * ```php
 * use KaririCode\EventDispatcher\Attribute\EventListener;
 * use KaririCode\EventDispatcher\Core\EventDispatcher;
 * use KaririCode\EventDispatcher\Core\ListenerProvider;
 * use KaririCode\EventDispatcher\Integration\ClassDiscoveryBridge;
 *
 * final class OrderPlaced
 * {
 *     public function __construct(public string $orderId) {}
 * }
 *
 * #[EventListener(OrderPlaced::class, priority: 100)]
 * final class SendOrderConfirmation
 * {
 *     public static array $sent = [];
 *     public function __invoke(OrderPlaced $event): void { self::$sent[] = $event->orderId; }
 * }
 *
 * $provider = new ListenerProvider();
 * (new ClassDiscoveryBridge($provider))->registerFromClasses([SendOrderConfirmation::class]);
 * (new EventDispatcher($provider))->dispatch(new OrderPlaced('A-1001'));
 *
 * assert(SendOrderConfirmation::$sent === ['A-1001']);
 * ```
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
