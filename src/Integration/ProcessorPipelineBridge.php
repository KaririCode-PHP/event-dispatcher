<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Integration;

use KaririCode\Contract\Processor\Processor;
use KaririCode\EventDispatcher\Contract\ListenerMiddleware;
use KaririCode\EventDispatcher\Exception\UnexpectedResultException;

/**
 * Listener middleware that runs a processor over the event, once before
 * its first listener or after every listener, to enrich or validate it in
 * place.
 *
 * Preconditions: a kariricode/contract `Processor`, such as a
 * kariricode/processor-pipeline pipeline. PSR-14 gives every listener the
 * dispatched instance, so the processor may change the event but must not
 * replace it: returning another object throws
 * UnexpectedResultException::eventSubstituted() (ED_8152). Other results are
 * ignored; to turn an event into a new one, process it before dispatch().
 *
 * Thread-safety: not safe to share across concurrent dispatches of the
 * same event; it remembers the events already processed, weakly, so they
 * are freed with the event.
 *
 * Side effects: runs the processor; in pre-process mode (the default) once
 * per event instance, in post-process mode after each listener.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Contract\Processor\Processor;
 * use KaririCode\EventDispatcher\Core\EventDispatcher;
 * use KaririCode\EventDispatcher\Core\ListenerProvider;
 * use KaririCode\EventDispatcher\Integration\ProcessorPipelineBridge;
 *
 * final class OrderPlaced
 * {
 *     public string $currency = '';
 * }
 * $enrich = new class implements Processor {
 *     public function process(mixed $input): mixed
 *     {
 *         $input->currency = 'BRL';
 *         return $input;
 *     }
 * };
 * $provider = new ListenerProvider();
 * $dispatcher = new EventDispatcher($provider);
 * $dispatcher->addMiddleware(new ProcessorPipelineBridge($enrich));
 * $dispatcher->listen(OrderPlaced::class, 'spl_object_id');
 *
 * assert($dispatcher->dispatch(new OrderPlaced())->currency === 'BRL');
 * ```
 *
 * References: ADR-005, ADR-011; Spec V4.3.3 §31; kariricode/contract
 * `Processor\Processor`. ARFA 1.3 P1: the event keeps its identity
 * through the pipeline.
 *
 * @see https://www.php-fig.org/psr/psr-14/#events
 *
 * @api
 */
final class ProcessorPipelineBridge implements ListenerMiddleware
{
    /** @var \WeakMap<object, mixed> events already pre-processed */
    private \WeakMap $preProcessed;

    public function __construct(
        private readonly Processor $pipeline,
        private readonly bool $preProcess = true,
    ) {
        $this->preProcessed = new \WeakMap();
    }

    #[\Override]
    public function process(object $event, string $listener, \Closure $next): void
    {
        if (!$this->preProcess) {
            $next($event);
            $this->assertSameEvent($event, $this->pipeline->process($event));

            return;
        }

        if (!isset($this->preProcessed[$event])) {
            $this->assertSameEvent($event, $this->pipeline->process($event));
            $this->preProcessed[$event] = true;
        }

        $next($event);
    }

    private function assertSameEvent(object $event, mixed $result): void
    {
        if (is_object($result) && $result !== $event) {
            throw UnexpectedResultException::eventSubstituted($event::class, $result::class);
        }
    }
}
