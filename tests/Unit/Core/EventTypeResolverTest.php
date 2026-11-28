<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Unit\Core;

use KaririCode\EventDispatcher\Core\Event;
use KaririCode\EventDispatcher\Core\EventTypeResolver;
use KaririCode\EventDispatcher\Tests\Fixtures\DomainEvent;
use KaririCode\EventDispatcher\Tests\Fixtures\GenericEvent;
use KaririCode\EventDispatcher\Tests\Fixtures\PaymentReceived;
use PHPUnit\Framework\TestCase;

final class EventTypeResolverTest extends TestCase
{
    public function testClassComesFirstThenParentsThenInterfaces(): void
    {
        $types = (new EventTypeResolver())->resolve(new PaymentReceived('p'));

        self::assertSame(PaymentReceived::class, $types[0]);
        self::assertSame(Event::class, $types[1]);
        self::assertContains(DomainEvent::class, $types);
        self::assertSame(array_values(array_unique($types)), $types, 'no duplicates');
    }

    public function testPlainObjectResolvesToItsClassOnly(): void
    {
        self::assertSame([GenericEvent::class], (new EventTypeResolver())->resolve(new GenericEvent()));
    }
}
