<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Unit\Core;

use KaririCode\EventDispatcher\Contract\EventSubscriber;
use KaririCode\EventDispatcher\Core\ListenerProvider;
use KaririCode\EventDispatcher\Core\SubscriberBinder;
use KaririCode\EventDispatcher\Exception\EdCode;
use KaririCode\EventDispatcher\Exception\InvalidListenerException;
use KaririCode\EventDispatcher\Tests\Fixture\GenericEvent;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SubscriberBinderTest extends TestCase
{
    /**
     * @param array<array-key, mixed> $map
     */
    private function subscriber(array $map): EventSubscriber
    {
        return new class ($map) implements EventSubscriber {
            /** @var list<string> */
            public array $calls = [];

            /** @param array<array-key, mixed> $map */
            public function __construct(private readonly array $map) {}

            public function getSubscribedEvents(): array
            {
                return $this->map;
            }

            public function first(object $e): void
            {
                $this->calls[] = 'first';
            }

            public function second(object $e): void
            {
                $this->calls[] = 'second';
            }
        };
    }

    #[Test]
    public function allThreeShapesAndPriorities(): void
    {
        $provider = new ListenerProvider();
        $subscriber = $this->subscriber([
            GenericEvent::class => [['first', -5], ['second', 5]],
            'Other\\Event' => 'first',
            'Third\\Event' => ['second', 1],
        ]);

        self::assertSame(4, (new SubscriberBinder())->bind($subscriber, $provider));

        foreach ($provider->getListenersForEvent(new GenericEvent()) as $listener) {
            $listener(new GenericEvent());
        }
        self::assertSame(['second', 'first'], $subscriber->calls);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function malformedSpecs(): iterable
    {
        yield 'empty array' => [[]];
        yield 'integer' => [42];
        yield 'non-int priority' => [['first', 'high']];
        yield 'list with scalar entry' => [[['first', 1], 'second']];
    }

    /**
     * Regression (4.0.x): malformed entries were skipped silently.
     */
    #[DataProvider('malformedSpecs')]
    #[Group('fail-closed')]
    #[Test]
    public function malformedSpecFailsFast(mixed $spec): void
    {
        $this->expectException(InvalidListenerException::class);
        $this->expectExceptionCode(EdCode::InvalidSubscription->value);

        (new SubscriberBinder())->bind($this->subscriber([GenericEvent::class => $spec]), new ListenerProvider());
    }

    #[Group('fail-closed')]
    #[Test]
    public function aListInPlaceOfAMapFailsFastAndRegistersNothing(): void
    {
        $provider = new ListenerProvider();

        try {
            (new SubscriberBinder())->bind($this->subscriber([GenericEvent::class => 'first', 0 => 'second']), $provider);
            self::fail('Expected InvalidListenerException');
        } catch (InvalidListenerException $invalid) {
            self::assertSame(EdCode::InvalidSubscription->value, $invalid->getCode());
            self::assertSame('0', $invalid->eventName);
        }

        self::assertSame(0, $provider->listenerCount(GenericEvent::class));
    }

    #[Group('fail-closed')]
    #[Test]
    public function unknownMethodFailsFast(): void
    {
        $this->expectException(InvalidListenerException::class);
        $this->expectExceptionCode(EdCode::InvalidListenerMethod->value);

        (new SubscriberBinder())->bind($this->subscriber([GenericEvent::class => 'missing']), new ListenerProvider());
    }

    #[Test]
    public function shapesWithoutPriorityDefaultToZero(): void
    {
        $provider = new ListenerProvider();
        $before = static function (): void {};
        $after = static function (): void {};
        $provider->listen(GenericEvent::class, $before, 0);
        (new SubscriberBinder())->bind($this->subscriber([GenericEvent::class => 'first']), $provider);
        (new SubscriberBinder())->bind($this->subscriber([GenericEvent::class => [['second']]]), $provider);
        $provider->listen(GenericEvent::class, $after, 0);

        $listeners = iterator_to_array($provider->getListenersForEvent(new GenericEvent()), false);

        self::assertCount(4, $listeners);
        self::assertSame($before, $listeners[0]);
        self::assertSame(['first', 'second'], [$listeners[1][1], $listeners[2][1]]);
        self::assertSame($after, $listeners[3]);
    }
}
