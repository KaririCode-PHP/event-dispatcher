<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\ValueObject;

/**
 * Envelope of a dispatched event: a random 128-bit id, the event class, the
 * UTC time of creation, and optional correlation and causation ids.
 *
 * The ids are plain strings; mapping them to a tracing system, such as W3C
 * Trace Context, is the caller's concern.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable.
 *
 * Side effects: create() reads the clock and the CSPRNG.
 *
 * Example:
 *
 * ```php
 * use KaririCode\EventDispatcher\ValueObject\EventMetadata;
 *
 * final class OrderPlaced
 * {
 *     public function __construct(public string $orderId) {}
 * }
 *
 * $metadata = EventMetadata::create(new OrderPlaced('A-1001'), correlationId: 'req-7f3a');
 *
 * assert($metadata->eventName === OrderPlaced::class);
 * assert($metadata->correlationId === 'req-7f3a');
 * ```
 *
 * References: ADR-007; Spec V4.3.3 §5.2. ARFA 1.3 P1 and P5: immutable
 * correlation data.
 *
 * @see https://www.w3.org/TR/trace-context/
 *
 * @api
 */
final readonly class EventMetadata
{
    public function __construct(
        public string $eventId,
        public string $eventName,
        public \DateTimeImmutable $occurredAt,
        public ?string $correlationId = null,
        public ?string $causationId = null,
        public ?string $source = null,
    ) {}

    public static function create(object $event, ?string $correlationId = null, ?string $causationId = null): self
    {
        return new self(
            eventId: bin2hex(random_bytes(16)),
            eventName: $event::class,
            occurredAt: new \DateTimeImmutable('now', new \DateTimeZone('UTC')),
            correlationId: $correlationId,
            causationId: $causationId,
            source: null,
        );
    }
}
