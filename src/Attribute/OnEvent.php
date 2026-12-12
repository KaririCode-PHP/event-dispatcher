<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Attribute;

/**
 * Method-level listener binding read by ClassDiscoveryBridge: the annotated
 * public method listens to one event type.
 *
 * A per-method alternative to EventSubscriber::getSubscribedEvents(); all
 * annotated methods of a class share one instance.
 *
 * Preconditions: placed on a public method of a class the bridge can build.
 *
 * Thread-safety: an immutable value.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     final class UserLifecycleSubscriber
 *     {
 *         #[OnEvent(UserCreated::class, priority: 50)]
 *         public function onUserCreated(UserCreated $event): void {}
 *     }
 *
 * References: ADR-005; Spec V4.3.3 §5.2, §30. ARFA 1.3 P4: bindings are
 * plain PHP metadata, independent of transport.
 *
 * @see https://www.php.net/manual/en/language.attributes.php
 *
 * @api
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
    ) {}
}
