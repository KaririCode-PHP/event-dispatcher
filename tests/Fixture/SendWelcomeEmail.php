<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Fixture;

use KaririCode\EventDispatcher\Attribute\EventListener;

#[EventListener(UserCreated::class, priority: 10)]
final class SendWelcomeEmail
{
    public bool $invoked = false;

    public function __invoke(UserCreated $event): void
    {
        $this->invoked = true;
    }
}
