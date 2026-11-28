<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Attribute;

/**
 * Declares a public method as a listener for ClassDiscoveryBridge.
 *
 * Per-method alternative to EventSubscriber::getSubscribedEvents(); all
 * annotated methods of a class share one instance.
 *
 * ```php
 * final class UserLifecycleSubscriber
 * {
 *     #[OnEvent(UserCreated::class, priority: 50)]
 *     public function onUserCreated(UserCreated $event): void { ... }
 *
 *     #[OnEvent(UserDeleted::class)]
 *     public function onUserDeleted(UserDeleted $event): void { ... }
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
#[\Attribute(\Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final readonly class OnEvent
{
    /**
     * @param class-string $event    FQCN of the event to listen for
     * @param int          $priority Higher values execute first (default 0)
     */
    public function __construct(
        public string $event,
        public int $priority = 0,
    ) {
    }
}
