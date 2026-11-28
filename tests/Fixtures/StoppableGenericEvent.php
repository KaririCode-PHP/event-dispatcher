<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Fixtures;

use Psr\EventDispatcher\StoppableEventInterface;

/**
 * Stoppable event implementing the PSR-14 interface directly.
 */
final class StoppableGenericEvent implements StoppableEventInterface
{
    public int $handlerCount = 0;

    private bool $stopped = false;

    public function isPropagationStopped(): bool
    {
        return $this->stopped;
    }

    public function stop(): void
    {
        $this->stopped = true;
    }
}
