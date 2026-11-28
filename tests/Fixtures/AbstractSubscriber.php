<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Fixtures;

use KaririCode\EventDispatcher\Contract\EventSubscriber;

/**
 * Abstract base subscriber: discovery skips it (it cannot be instantiated).
 */
abstract class AbstractSubscriber implements EventSubscriber
{
    public function getSubscribedEvents(): array
    {
        return [GenericEvent::class => 'handle'];
    }
}
