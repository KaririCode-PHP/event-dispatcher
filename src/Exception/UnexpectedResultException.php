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
 * ```php
 * use KaririCode\Contract\Processor\Processor;
 * use KaririCode\EventDispatcher\Core\EventDispatcher;
 * use KaririCode\EventDispatcher\Core\ListenerProvider;
 * use KaririCode\EventDispatcher\Exception\EdCode;
 * use KaririCode\EventDispatcher\Exception\UnexpectedResultException;
 * use KaririCode\EventDispatcher\Integration\ProcessorPipelineBridge;
 *
 * final class OrderPlaced
 * {
 *     public function __construct(public string $orderId) {}
 * }
 *
 * $replacing = new class implements Processor {
 *     public function process(mixed $input): mixed { return new stdClass(); }
 * };
 * $provider = new ListenerProvider();
 * $dispatcher = new EventDispatcher($provider);
 * $dispatcher->addMiddleware(new ProcessorPipelineBridge($replacing));
 * $dispatcher->listen(OrderPlaced::class, 'spl_object_id');
 *
 * try {
 *     $dispatcher->dispatch(new OrderPlaced('A-1001'));
 * } catch (UnexpectedResultException $refused) {
 *     assert($refused->errorCode === EdCode::EventSubstituted);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-005, ADR-010, ADR-012; Specification 4.8.1 §8.4; family Protocol of
 * kariricode/contract. ARFA 1.3 P1: the dispatched event keeps its
 * identity.
 *
 * @see https://www.php-fig.org/psr/psr-14/#events
 *
 * @api
 */
final class UnexpectedResultException extends ProtocolException implements EventDispatcherException
{
    /** The class of the event that was dispatched. */
    public private(set) ?string $eventClass = null;

    /** The type the pipeline returned in its place. */
    public private(set) ?string $returnedType = null;

    /** The bridge that received the result. */
    public private(set) ?string $bridge = null;

    private function __construct(EdCode $code, string $message)
    {
        parent::__construct(errorCode: $code, message: $message);
    }

    public static function eventSubstituted(string $eventClass, string $returnedType): self
    {
        $substituted = new self(
            EdCode::EventSubstituted,
            "The pipeline returned '{$returnedType}' for event '{$eventClass}'"
            . '; PSR-14 gives every listener the dispatched instance, so change it in place',
        );
        $substituted->eventClass = $eventClass;
        $substituted->returnedType = $returnedType;

        return $substituted;
    }

    public static function spanWithoutEnd(string $bridge): self
    {
        $unexpected = new self(EdCode::UnexpectedResult, "'{$bridge}' received an unexpected result: expected a span exposing end()");
        $unexpected->bridge = $bridge;

        return $unexpected;
    }

    /**
     * @deprecated 5.1.0 Removed in 6.0.0: use spanWithoutEnd() (Specification 4.8.1 §8.4; ADR-012).
     */
    public static function unexpectedResult(string $bridge, string $expected): self
    {
        $unexpected = new self(EdCode::UnexpectedResult, "'{$bridge}' received an unexpected result: expected {$expected}");
        $unexpected->bridge = $bridge;

        return $unexpected;
    }
}
