<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Fixtures;

use KaririCode\EventDispatcher\Core\Event;

final readonly class PaymentReceived extends Event implements DomainEvent
{
    public function __construct(public string $paymentId)
    {
        parent::__construct();
    }
}
