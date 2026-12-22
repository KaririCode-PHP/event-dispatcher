<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Fixture;

use KaririCode\EventDispatcher\Contract\ListenerProvider as ListenerProviderContract;
use KaririCode\EventDispatcher\Core\ListenerProvider;

/** A provider that throws once it has taken as many listeners as it has room for. */
final class ProviderThatFills implements ListenerProviderContract
{
    public function __construct(
        public int $room,
        private readonly ListenerProvider $inner = new ListenerProvider(),
    ) {}

    public function listen(string $eventName, callable $listener, int $priority = 0): void
    {
        if ($this->room-- <= 0) {
            throw new \RuntimeException('provider full');
        }

        $this->inner->listen(eventName: $eventName, listener: $listener, priority: $priority);
    }

    public function remove(string $eventName, callable $listener): bool
    {
        return $this->inner->remove($eventName, $listener);
    }

    public function listenerCount(?string $eventName = null): int
    {
        return $this->inner->listenerCount($eventName);
    }

    public function clear(?string $eventName = null): void
    {
        $this->inner->clear($eventName);
    }

    public function getListenersForEvent(object $event): iterable
    {
        return $this->inner->getListenersForEvent($event);
    }
}
