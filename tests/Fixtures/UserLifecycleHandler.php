<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Fixtures;

use KaririCode\EventDispatcher\Attribute\OnEvent;

final class UserLifecycleHandler
{
    public bool $createdHandled = false;
    public bool $deletedHandled = false;

    #[OnEvent(UserCreated::class, priority: 5)]
    public function onCreated(UserCreated $event): void
    {
        $this->createdHandled = true;
    }

    #[OnEvent(UserDeleted::class)]
    public function onDeleted(UserDeleted $event): void
    {
        $this->deletedHandled = true;
    }
}
