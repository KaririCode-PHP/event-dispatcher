<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Unit\Provider;

use KaririCode\EventDispatcher\Core\ListenerProvider;
use KaririCode\EventDispatcher\Exception\EdCode;
use KaririCode\EventDispatcher\Exception\InvalidListenerException;
use KaririCode\EventDispatcher\Provider\AggregateProvider;
use KaririCode\EventDispatcher\Provider\WildcardProvider;
use KaririCode\EventDispatcher\Tests\Fixtures\GenericEvent;
use KaririCode\EventDispatcher\Tests\Fixtures\UserCreated;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\ListenerProviderInterface;

final class AggregateProviderTest extends TestCase
{
    public function testAggregatesListenersFromMultipleProviders(): void
    {
        $exact = new ListenerProvider();
        $wildcard = new WildcardProvider();

        $order = [];

        $exact->listen(UserCreated::class, static function () use (&$order): void {
            $order[] = 'exact';
        });

        $wildcard->listen(
            'KaririCode\\EventDispatcher\\Tests\\Fixtures\\User*',
            static function () use (&$order): void {
                $order[] = 'wildcard';
            },
        );

        $aggregate = new AggregateProvider($exact, $wildcard);

        foreach ($aggregate->getListenersForEvent(new UserCreated(1, 'a@b.com')) as $listener) {
            $listener(new UserCreated(1, 'a@b.com'));
        }

        self::assertSame(['exact', 'wildcard'], $order);
    }

    public function testAddProviderDynamically(): void
    {
        $aggregate = new AggregateProvider();
        $provider = new ListenerProvider();

        $called = false;
        $provider->listen(GenericEvent::class, static function () use (&$called): void {
            $called = true;
        });

        $aggregate->addProvider($provider);

        foreach ($aggregate->getListenersForEvent(new GenericEvent()) as $listener) {
            $listener(new GenericEvent());
        }

        self::assertTrue($called);
    }

    public function testEmptyAggregateYieldsNothing(): void
    {
        $aggregate = new AggregateProvider();
        $listeners = iterator_to_array($aggregate->getListenersForEvent(new GenericEvent()));

        self::assertEmpty($listeners);
    }

    /**
     * Regression (4.0.x): `yield from` re-used the inner keys (0, 1, …) of
     * each provider, so iterator_to_array() with preserved keys lost
     * listeners.
     */
    public function testYieldedKeysDoNotCollideAcrossProviders(): void
    {
        $a = new ListenerProvider();
        $b = new ListenerProvider();
        $a->listen(GenericEvent::class, static function (): void {});
        $b->listen(GenericEvent::class, static function (): void {});

        $listeners = iterator_to_array((new AggregateProvider($a, $b))->getListenersForEvent(new GenericEvent()));

        self::assertCount(2, $listeners);
    }

    public function testNonCallableFromInnerProviderFailsFast(): void
    {
        $provider = new AggregateProvider(new class implements ListenerProviderInterface {
            public function getListenersForEvent(object $event): iterable
            {
                yield 'not_a_function_' . bin2hex(random_bytes(4));
            }
        });

        $this->expectException(InvalidListenerException::class);
        $this->expectExceptionCode(EdCode::ListenerNotCallable->value);

        iterator_to_array($provider->getListenersForEvent(new GenericEvent()));
    }
}
