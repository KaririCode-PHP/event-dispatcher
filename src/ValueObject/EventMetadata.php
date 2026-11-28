<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\ValueObject;

/**
 * Immutable metadata attached to every dispatched event.
 *
 * Carries a random 128-bit event id, the event class, the UTC time of
 * creation and optional correlation/causation ids for tracing and
 * auditing. The ids are plain strings; mapping them to a tracing
 * system (e.g. W3C Trace Context) is the caller's concern.
 *
 * ARFA 1.3 P1: all fields are immutable after construction.
 * ARFA 1.3 P5: correlation data for observability.
 *
 * Spec V4.0 Type Taxonomy: Value Object.
 *
 * @see https://www.php-fig.org/psr/psr-14/#events
 *
 * @package KaririCode\EventDispatcher\ValueObject
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @license MIT
 * @since   4.0.0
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
    ) {
    }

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
