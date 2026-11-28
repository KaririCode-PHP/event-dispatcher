<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Unit\Core;

use KaririCode\EventDispatcher\Contract\EventSubscriber;
use KaririCode\EventDispatcher\Core\ListenerProvider;
use KaririCode\EventDispatcher\Core\SubscriberBinder;
use KaririCode\EventDispatcher\Exception\InvalidListenerException;
use KaririCode\EventDispatcher\Tests\Fixtures\GenericEvent;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SubscriberBinderTest extends TestCase
{
    /**
     * @param array<string, mixed> $map
     */
    private function subscriber(array $map): EventSubscriber
    {
        return new class ($map) implements EventSubscriber {
            /** @var list<string> */
            public array $calls = [];

            /** @param array<string, mixed> $map */
            public function __construct(private readonly array $map)
            {
            }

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

    public function testAllThreeShapesAndPriorities(): void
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
    public function testMalformedSpecFailsFast(mixed $spec): void
    {
        $this->expectException(InvalidListenerException::class);
        $this->expectExceptionCode(InvalidListenerException::INVALID_SUBSCRIPTION);

        (new SubscriberBinder())->bind($this->subscriber([GenericEvent::class => $spec]), new ListenerProvider());
    }

    public function testUnknownMethodFailsFast(): void
    {
        $this->expectException(InvalidListenerException::class);
        $this->expectExceptionCode(InvalidListenerException::INVALID_METHOD);

        (new SubscriberBinder())->bind($this->subscriber([GenericEvent::class => 'missing']), new ListenerProvider());
    }

    public function testShapesWithoutPriorityDefaultToZero(): void
    {
        $provider = new ListenerProvider();
        $before = static function (): void {
        };
        $after = static function (): void {
        };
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
