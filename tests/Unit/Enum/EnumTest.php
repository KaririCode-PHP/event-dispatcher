<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Unit\Enum;

use KaririCode\EventDispatcher\Enum\ListenerPriority;
use PHPUnit\Framework\TestCase;

final class EnumTest extends TestCase
{
    public function testListenerPriorityCases(): void
    {
        $cases = ListenerPriority::cases();

        self::assertCount(4, $cases);
    }

    public function testListenerPriorityWeights(): void
    {
        self::assertSame(-256, ListenerPriority::Monitor->weight());
        self::assertSame(0, ListenerPriority::Normal->weight());
        self::assertSame(128, ListenerPriority::High->weight());
        self::assertSame(256, ListenerPriority::Critical->weight());
    }

    public function testPriorityWeightsAreStrictlyOrdered(): void
    {
        self::assertLessThan(
            ListenerPriority::Normal->weight(),
            ListenerPriority::Monitor->weight(),
        );
        self::assertLessThan(
            ListenerPriority::High->weight(),
            ListenerPriority::Normal->weight(),
        );
        self::assertLessThan(
            ListenerPriority::Critical->weight(),
            ListenerPriority::High->weight(),
        );
    }
}
