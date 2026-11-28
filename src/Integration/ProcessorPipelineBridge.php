<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Integration;

use KaririCode\EventDispatcher\Contract\ListenerMiddleware;
use KaririCode\EventDispatcher\Exception\IntegrationException;

/**
 * Runs a kariricode/processor-pipeline over events around listeners.
 *
 * Pre-process mode (default): the pipeline runs once per event instance,
 * before its first listener. Post-process mode: it runs after each
 * listener. Any object exposing `process(object $event): mixed` works
 * (duck typing, validated on construction).
 *
 * PSR-14 requires every listener to receive the dispatched instance, so
 * the pipeline may enrich or validate the event in place but must not
 * replace it: returning a different object raises
 * IntegrationException::eventSubstituted() (8152). Non-object results
 * are ignored. To transform an event into a new one, run the pipeline
 * before calling dispatch().
 *
 * ARFA 1.3 P2 (Reactive Flow Composition). Spec V4.0: integration
 * without duplication.
 *
 * @see https://www.php-fig.org/psr/psr-14/#events
 *
 * @package KaririCode\EventDispatcher\Integration
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @license MIT
 * @since   4.0.0
 */
final class ProcessorPipelineBridge implements ListenerMiddleware
{
    /** @var \WeakMap<object, true> event instances already pre-processed */
    private \WeakMap $preProcessed;

    public function __construct(
        private readonly object $pipeline,
        private readonly bool $preProcess = true,
    ) {
        if (!method_exists($pipeline, 'process')) {
            throw IntegrationException::incompatibleCollaborator(
                self::class,
                'pipeline',
                'process(object $event): mixed',
            );
        }

        $this->preProcessed = new \WeakMap();
    }

    public function process(object $event, string $listener, \Closure $next): void
    {
        if (!$this->preProcess) {
            $next($event);
            $this->runPipeline($event);

            return;
        }

        if (!isset($this->preProcessed[$event])) {
            $this->runPipeline($event);
            $this->preProcessed[$event] = true;
        }

        $next($event);
    }

    private function runPipeline(object $event): void
    {
        $pipeline = $this->pipeline;
        assert(method_exists($pipeline, 'process'), 'validated in the constructor');

        $result = $pipeline->process($event);

        if (is_object($result) && $result !== $event) {
            throw IntegrationException::eventSubstituted($event::class, $result::class);
        }
    }
}
