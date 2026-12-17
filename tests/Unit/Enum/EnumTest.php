<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Unit\Enum;

use KaririCode\EventDispatcher\Enum\ListenerPriority;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class EnumTest extends TestCase
{
    #[Test]
    public function listenerPriorityCases(): void
    {
        $cases = ListenerPriority::cases();

        self::assertCount(4, $cases);
    }

    #[Test]
    public function listenerPriorityWeights(): void
    {
        self::assertSame(-256, ListenerPriority::Monitor->weight());
        self::assertSame(0, ListenerPriority::Normal->weight());
        self::assertSame(128, ListenerPriority::High->weight());
        self::assertSame(256, ListenerPriority::Critical->weight());
    }

    #[Test]
    public function priorityWeightsAreStrictlyOrdered(): void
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
