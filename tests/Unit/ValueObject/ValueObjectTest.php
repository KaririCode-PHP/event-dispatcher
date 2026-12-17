<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Unit\ValueObject;

use KaririCode\EventDispatcher\Attribute\EventListener;
use KaririCode\EventDispatcher\Attribute\OnEvent;
use KaririCode\EventDispatcher\Tests\Fixture\GenericEvent;
use KaririCode\EventDispatcher\ValueObject\DispatchResult;
use KaririCode\EventDispatcher\ValueObject\EventMetadata;
use KaririCode\EventDispatcher\ValueObject\ListenerResult;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ValueObjectTest extends TestCase
{
    // ── EventMetadata ────────────────────────────────────────────────────

    #[Test]
    public function eventMetadataCreate(): void
    {
        $event = new GenericEvent();
        $metadata = EventMetadata::create($event, 'corr-1', 'cause-2');

        self::assertSame(GenericEvent::class, $metadata->eventName);
        self::assertSame('corr-1', $metadata->correlationId);
        self::assertSame('cause-2', $metadata->causationId);
        self::assertNotEmpty($metadata->eventId);
        self::assertSame(32, strlen($metadata->eventId)); // 16 bytes hex = 32 chars
        self::assertNull($metadata->source);
        self::assertInstanceOf(\DateTimeImmutable::class, $metadata->occurredAt);
    }

    #[Test]
    public function eventMetadataCreateDefaults(): void
    {
        $metadata = EventMetadata::create(new GenericEvent());

        self::assertNull($metadata->correlationId);
        self::assertNull($metadata->causationId);
    }

    #[Test]
    public function eventMetadataImmutability(): void
    {
        $metadata = new EventMetadata(
            eventId: 'id-1',
            eventName: 'event.name',
            occurredAt: new \DateTimeImmutable(),
        );

        $reflection = new \ReflectionClass($metadata);
        self::assertTrue($reflection->isReadOnly());
    }

    // ── ListenerResult ───────────────────────────────────────────────────

    #[Test]
    public function listenerResultSuccess(): void
    {
        $result = new ListenerResult(
            listenerName: 'MyListener::handle',
            durationMs: 1.234,
            succeeded: true,
        );

        self::assertSame('MyListener::handle', $result->listenerName);
        self::assertSame(1.234, $result->durationMs);
        self::assertTrue($result->succeeded);
        self::assertNull($result->error);
    }

    #[Test]
    public function listenerResultFailure(): void
    {
        $error = new \RuntimeException('fail');
        $result = new ListenerResult(
            listenerName: 'Bad::listener',
            durationMs: 0.5,
            succeeded: false,
            error: $error,
        );

        self::assertFalse($result->succeeded);
        self::assertSame($error, $result->error);
    }

    // ── DispatchResult ───────────────────────────────────────────────────

    #[Test]
    public function dispatchResult(): void
    {
        $event = new GenericEvent();
        $metadata = EventMetadata::create($event);
        $listenerResult = new ListenerResult('L1', 0.5, true);

        $result = new DispatchResult(
            event: $event,
            metadata: $metadata,
            listenersInvoked: 1,
            propagationStopped: false,
            durationMs: 1.0,
            listenerResults: [$listenerResult],
        );

        self::assertSame($event, $result->event);
        self::assertSame($metadata, $result->metadata);
        self::assertSame(1, $result->listenersInvoked);
        self::assertFalse($result->propagationStopped);
        self::assertSame(1.0, $result->durationMs);
        self::assertCount(1, $result->listenerResults);
    }

    #[Test]
    public function dispatchResultImmutability(): void
    {
        $reflection = new \ReflectionClass(DispatchResult::class);
        self::assertTrue($reflection->isReadOnly());
    }

    #[Test]
    public function attributeDefaults(): void
    {
        $listener = new EventListener('App\\Event');
        $onEvent = new OnEvent('App\\Event');

        self::assertSame(0, $listener->priority);
        self::assertNull($listener->method);
        self::assertSame(0, $onEvent->priority);
    }
}
