<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Fixtures;

use KaririCode\EventDispatcher\Core\StoppableEvent;

/**
 * First-responder event built on the StoppableEvent base class.
 */
final class RouteRequested extends StoppableEvent
{
    public ?string $handler = null;

    public function __construct(public readonly string $path)
    {
        parent::__construct();
    }
}
