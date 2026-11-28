<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Fixtures;

use KaririCode\EventDispatcher\Attribute\OnEvent;
use KaririCode\EventDispatcher\Contract\EventSubscriber;

/**
 * Subscriber that also uses #[OnEvent]: discovery must share one instance.
 */
final class HybridSubscriber implements EventSubscriber
{
    public function getSubscribedEvents(): array
    {
        return [GenericEvent::class => 'fromSubscription'];
    }

    public function fromSubscription(GenericEvent $event): void
    {
    }

    #[OnEvent(GenericEvent::class)]
    public function fromAttribute(GenericEvent $event): void
    {
    }
}
