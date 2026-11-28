<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\ValueObject;

/**
 * Immutable outcome of a single event dispatch cycle.
 *
 * Captures which listeners executed, their timing and errors, and
 * whether propagation was stopped early. Returned by
 * dispatchWithResult() on EventDispatcher and AsyncDispatcher.
 *
 * ARFA 1.3 P1 (Immutable State Transformation) and P5 (Continuous
 * Observability). Spec V4.0 Type Taxonomy: Value Object.
 *
 * @see https://www.php-fig.org/psr/psr-14/#error-handling
 *
 * @package KaririCode\EventDispatcher\ValueObject
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @license MIT
 * @since   4.0.0
 */
final readonly class DispatchResult
{
    /**
     * @param object               $event              The (possibly modified) event object
     * @param EventMetadata        $metadata            Correlation and timing data
     * @param int                  $listenersInvoked    Count of listeners that executed
     * @param bool                 $propagationStopped  Whether a listener stopped propagation
     * @param float                $durationMs          Total dispatch duration in milliseconds
     * @param list<ListenerResult> $listenerResults     Per-listener outcomes
     */
    public function __construct(
        public object $event,
        public EventMetadata $metadata,
        public int $listenersInvoked,
        public bool $propagationStopped,
        public float $durationMs,
        public array $listenerResults = [],
    ) {
    }
}
