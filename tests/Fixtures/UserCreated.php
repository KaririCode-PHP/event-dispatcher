<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Fixtures;

use KaririCode\EventDispatcher\Core\Event;

final readonly class UserCreated extends Event
{
    public function __construct(
        public int $userId,
        public string $email,
    ) {
        parent::__construct();
    }
}
