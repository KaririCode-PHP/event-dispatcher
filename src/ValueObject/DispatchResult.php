<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\ValueObject;

/**
 * Outcome of one dispatch: which listeners ran, how long each took, which
 * failed and whether propagation stopped early.
 *
 * Returned by EventDispatcher::dispatchWithResult() and
 * AsyncDispatcher::dispatchWithResult().
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $result = $dispatcher->dispatchWithResult(new UserCreated($id));
 *     $failed = array_filter($result->listenerResults, static fn(ListenerResult $r): bool => !$r->succeeded);
 *
 * References: SPEC-001; Spec V4.3.3 §5.2, §8.2. ARFA 1.3 P1 and P5: an
 * immutable, observable record.
 *
 * @see https://www.php-fig.org/psr/psr-14/#error-handling
 *
 * @api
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
    ) {}
}
