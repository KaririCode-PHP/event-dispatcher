<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Fixtures;

use KaririCode\EventDispatcher\Attribute\EventListener;

/**
 * Class-level binding without __invoke(): discovery must reject it.
 */
#[EventListener(GenericEvent::class)]
final class NotInvokableListener
{
}
