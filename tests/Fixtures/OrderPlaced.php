<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Fixtures;

use KaririCode\EventDispatcher\Core\Event;

final readonly class OrderPlaced extends Event
{
    public function __construct(
        public string $orderId,
        public float $total,
    ) {
        parent::__construct();
    }
}
