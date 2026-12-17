<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Fixture;

use KaririCode\EventDispatcher\Core\Event;

final readonly class UserDeleted extends Event
{
    public function __construct(public int $userId)
    {
        parent::__construct();
    }
}
