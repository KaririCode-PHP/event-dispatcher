<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Attribute;

/**
 * Declares a class-level listener binding for ClassDiscoveryBridge.
 *
 * Without `method`, the class itself is the listener and must define
 * __invoke(); with `method`, that public method is registered. The
 * attribute is repeatable, one binding per event type.
 *
 * ```php
 * #[EventListener(OrderPlaced::class, priority: 100)]
 * final class SendOrderConfirmation
 * {
 *     public function __invoke(OrderPlaced $event): void { ... }
 * }
 * ```
 *
 * ARFA 1.3 P4 (Protocol Agnosticism). Spec V4.0 Type Taxonomy: Value
 * Object (final readonly attribute).
 *
 * @see https://www.php.net/manual/en/language.attributes.php
 *
 * @package KaririCode\EventDispatcher\Attribute
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @license MIT
 * @since   4.0.0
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
    ) {
    }
}
