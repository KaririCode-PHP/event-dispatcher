<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Fixture;

use KaririCode\EventDispatcher\Attribute\EventListener;

/**
 * Class-level binding without __invoke(): discovery must reject it.
 */
#[EventListener(GenericEvent::class)]
final class NotInvokableListener {}
