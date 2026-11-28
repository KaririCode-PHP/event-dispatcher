<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Fixtures;

use KaririCode\EventDispatcher\Contract\EventSubscriber;

final class OrderSubscriber implements EventSubscriber
{
    public bool $placedHandled = false;
    public bool $createdHandled = false;

    public function getSubscribedEvents(): array
    {
        return [
            OrderPlaced::class => ['onOrderPlaced', 100],
            UserCreated::class => 'onUserCreated',
        ];
    }

    public function onOrderPlaced(OrderPlaced $event): void
    {
        $this->placedHandled = true;
    }

    public function onUserCreated(UserCreated $event): void
    {
        $this->createdHandled = true;
    }
}
