<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Exception;

use KaririCode\Exception\ProtocolException;

/**
 * A collaborator of a bridge returned a value its role does not allow: a
 * processor that replaced the event, a tracer whose span cannot be ended.
 *
 * Preconditions: thrown after the collaborator returned; the event keeps
 * its identity, as PSR-14 requires.
 *
 * Thread-safety: an exception belongs to the call that threw it.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     try {
 *         $dispatcher->dispatch($event);
 *     } catch (UnexpectedResultException $e) {
 *         $replaced = $e->errorCode === EdCode::EventSubstituted;
 *     }
 *
 * References: ADR-005, ADR-010; Spec V4.3.3 §8.4; family Protocol of
 * kariricode/contract. ARFA 1.3 P1: the dispatched event keeps its
 * identity.
 *
 * @see https://www.php-fig.org/psr/psr-14/#events
 *
 * @api
 */
final class UnexpectedResultException extends ProtocolException implements EventDispatcherException
{
    private function __construct(EdCode $code, string $message)
    {
        parent::__construct(errorCode: $code, message: $message);
    }

    public static function eventSubstituted(string $eventClass, string $returnedType): self
    {
        return new self(
            EdCode::EventSubstituted,
            "The pipeline returned '{$returnedType}' for event '{$eventClass}'"
            . '; PSR-14 gives every listener the dispatched instance, so change it in place',
        );
    }

    public static function unexpectedResult(string $bridge, string $expected): self
    {
        return new self(EdCode::UnexpectedResult, "'{$bridge}' received an unexpected result: expected {$expected}");
    }
}
