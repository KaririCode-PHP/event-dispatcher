<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Unit\Provider;

use KaririCode\EventDispatcher\Exception\EdCode;
use KaririCode\EventDispatcher\Exception\ProviderException;
use KaririCode\EventDispatcher\Provider\WildcardProvider;
use KaririCode\EventDispatcher\Tests\Fixture\GenericEvent;
use KaririCode\EventDispatcher\Tests\Fixture\OrderPlaced;
use KaririCode\EventDispatcher\Tests\Fixture\PaymentReceived;
use KaririCode\EventDispatcher\Tests\Fixture\UserCreated;
use KaririCode\EventDispatcher\Tests\Fixture\UserDeleted;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class WildcardProviderTest extends TestCase
{
    private WildcardProvider $provider;

    protected function setUp(): void
    {
        $this->provider = new WildcardProvider();
    }

    #[Test]
    public function matchesNamespacePrefix(): void
    {
        $called = false;

        // UserCreated FQCN: KaririCode\EventDispatcher\Tests\Fixture\UserCreated
        $this->provider->listen(
            'KaririCode\\EventDispatcher\\Tests\\Fixture\\User*',
            static function () use (&$called): void {
                $called = true;
            },
        );

        $listeners = iterator_to_array($this->provider->getListenersForEvent(new UserCreated(1, 'a@b.com')));
        self::assertCount(1, $listeners);
        $listeners[0](new UserCreated(1, 'a@b.com'));
        self::assertTrue($called);
    }

    #[Test]
    public function matchesMultipleEventsUnderPrefix(): void
    {
        $count = 0;
        $this->provider->listen(
            'KaririCode\\EventDispatcher\\Tests\\Fixture\\User*',
            static function () use (&$count): void {
                ++$count;
            },
        );

        foreach ($this->provider->getListenersForEvent(new UserCreated(1, 'a@b.com')) as $l) {
            $l(new UserCreated(1, 'a@b.com'));
        }
        foreach ($this->provider->getListenersForEvent(new UserDeleted(1)) as $l) {
            $l(new UserDeleted(1));
        }

        self::assertSame(2, $count);
    }

    #[Test]
    public function doesNotMatchUnrelatedEvents(): void
    {
        $this->provider->listen(
            'KaririCode\\EventDispatcher\\Tests\\Fixture\\User*',
            static function (): void {},
        );

        $listeners = iterator_to_array($this->provider->getListenersForEvent(new OrderPlaced('O1', 10.0)));
        self::assertEmpty($listeners);
    }

    #[Test]
    public function priorityOrdering(): void
    {
        $order = [];

        $this->provider->listen(
            'KaririCode\\EventDispatcher\\Tests\\Fixture\\User*',
            static function () use (&$order): void {
                $order[] = 'low';
            },
            -10,
        );

        $this->provider->listen(
            'KaririCode\\EventDispatcher\\Tests\\Fixture\\User*',
            static function () use (&$order): void {
                $order[] = 'high';
            },
            100,
        );

        foreach ($this->provider->getListenersForEvent(new UserCreated(1, 'a@b.com')) as $l) {
            $l(new UserCreated(1, 'a@b.com'));
        }

        self::assertSame(['high', 'low'], $order);
    }

    #[Group('fail-closed')]
    #[Test]
    public function invalidPatternThrows(): void
    {
        $this->expectException(ProviderException::class);
        $this->expectExceptionCode(EdCode::InvalidPattern->value);

        $this->provider->listen('NoWildcard', static function (): void {});
    }

    #[Test]
    public function patternMatchesParentAndInterfaceNames(): void
    {
        $provider = new WildcardProvider();
        $provider->listen('KaririCode\\EventDispatcher\\Core\\*', static function (): void {});
        $provider->listen('KaririCode\\EventDispatcher\\Tests\\Fixture\\Domain*', static function (): void {});

        // PaymentReceived extends Core\Event and implements Fixtures\DomainEvent.
        self::assertCount(2, iterator_to_array($provider->getListenersForEvent(new PaymentReceived('p'))));
    }

    #[Test]
    public function listenerMatchingSeveralTypesIsYieldedOnce(): void
    {
        $provider = new WildcardProvider();
        $provider->listen('KaririCode\\*', static function (): void {});

        self::assertCount(1, iterator_to_array($provider->getListenersForEvent(new PaymentReceived('p')), false));
    }

    #[Test]
    public function catchAllPattern(): void
    {
        $provider = new WildcardProvider();
        $provider->listen('*', static function (): void {});

        self::assertCount(1, iterator_to_array($provider->getListenersForEvent(new \stdClass()), false));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidPatterns(): iterable
    {
        yield 'no star' => ['App\\Event\\UserCreated'];
        yield 'inner star' => ['App\\*\\Created*'];
        yield 'double star' => ['App\\Event\\**'];
    }

    #[DataProvider('invalidPatterns')]
    #[Group('fail-closed')]
    #[Test]
    public function rejectsInvalidPatterns(string $pattern): void
    {
        $this->expectException(ProviderException::class);
        $this->expectExceptionCode(EdCode::InvalidPattern->value);

        (new WildcardProvider())->listen($pattern, static function (): void {});
    }

    #[Test]
    public function thePrefixIsMatchedUpToTheStar(): void
    {
        $provider = new WildcardProvider();
        $provider->listen('KaririCode\\EventDispatcher\\Tests\\Fixture\\UserC*', static function (): void {});

        self::assertCount(1, iterator_to_array($provider->getListenersForEvent(new UserCreated(1, 'a@b.c')), false));
        self::assertCount(0, iterator_to_array($provider->getListenersForEvent(new UserDeleted(1)), false));
    }

    #[Test]
    public function defaultPriorityAndFifoAmongEqualPriorities(): void
    {
        $provider = new WildcardProvider();
        $a = static function (): void {};
        $b = static function (): void {};
        $c = static function (): void {};
        $x = static function (): void {};
        $y = static function (): void {};
        $provider->listen('*', $a, 0);
        $provider->listen('*', $b);
        $provider->listen('*', $c, 0);
        $provider->listen('*', $x, 3);
        $provider->listen('*', $y, 3);

        self::assertSame([$x, $y, $a, $b, $c], iterator_to_array($provider->getListenersForEvent(new GenericEvent()), false));
    }

    /**
     * Equal priorities larger than the registration sequence make sure the
     * tiebreak really uses the sequence, not the priority.
     */
    #[Test]
    public function fifoAmongEqualPrioritiesAboveTheSequenceRange(): void
    {
        $provider = new WildcardProvider();
        $first = static function (): void {};
        $second = static function (): void {};
        $third = static function (): void {};
        $provider->listen('*', $first, 9);
        $provider->listen('*', $second, 9);
        $provider->listen('*', $third, 9);

        self::assertSame([$first, $second, $third], iterator_to_array($provider->getListenersForEvent(new GenericEvent()), false));
    }
}
