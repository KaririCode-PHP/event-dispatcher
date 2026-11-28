<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Fixtures;

use KaririCode\EventDispatcher\Attribute\EventListener;
use KaririCode\EventDispatcher\Attribute\OnEvent;

/**
 * Three bindings on one class: discovery must share a single instance.
 */
#[EventListener(GenericEvent::class, method: 'first')]
#[EventListener(GenericEvent::class, method: 'second', priority: -1)]
final class SharedStateListener
{
    public function first(GenericEvent $event): void
    {
    }

    #[OnEvent(GenericEvent::class)]
    public function second(GenericEvent $event): void
    {
    }
}
