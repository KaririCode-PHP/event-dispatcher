<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Fixtures;

/**
 * Plain object event — PSR-14 accepts any object.
 */
final class GenericEvent
{
    public bool $handled = false;
}
