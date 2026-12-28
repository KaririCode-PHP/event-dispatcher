<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Integration;

use KaririCode\EventDispatcher\Contract\ListenerMiddleware;
use KaririCode\EventDispatcher\Exception\MiddlewareException;
use KaririCode\EventDispatcher\Exception\UnexpectedResultException;

/**
 * Listener middleware that traces and measures every listener invocation:
 * one span named "event.listener" and three metrics.
 *
 * kariricode/contract defines no tracer or metrics interface, so the
 * collaborators are duck-typed after the OpenTelemetry API (ADR-011):
 * `startSpan(string $name, array $attributes)` on the tracer, `end()` on the
 * span (`setStatus()` and `recordException()` when present), and
 * `increment(string, array)` and `histogram(string, float, array)` on the
 * metrics collector. The span carries the event class and the listener
 * name as attributes, keeping span names low-cardinality. Metrics:
 * event.listener.invocations, event.listener.duration (ms) and
 * event.listener.errors, labelled `event` and `listener`.
 *
 * Preconditions: collaborators with those methods and those parameters. Only the
 * method names are checked, on construction (MiddlewareException ED_8153); other
 * parameters fail with a TypeError on the first listener call. The tracer and the
 * metrics of kariricode/observability 4.0 to 7.0 need an adapter for this reason.
 *
 * Thread-safety: holds no state; the collaborators keep their own.
 *
 * Side effects: starts and always ends a span, records the metrics, and
 * lets the listener's throwable propagate. A span without end() throws
 * UnexpectedResultException (ED_8154).
 *
 * Example:
 *
 * ```php
 * use KaririCode\EventDispatcher\Core\EventDispatcher;
 * use KaririCode\EventDispatcher\Core\ListenerProvider;
 * use KaririCode\EventDispatcher\Integration\ObservabilityBridge;
 *
 * final class OrderPlaced
 * {
 *     public function __construct(public string $orderId) {}
 * }
 *
 * $metrics = new class {
 *     public array $names = [];
 *     public function increment(string $name, array $labels): void { $this->names[] = $name; }
 *     public function histogram(string $name, float $value, array $labels): void
 *     {
 *         $this->names[] = $name;
 *     }
 * };
 * $provider = new ListenerProvider();
 * $dispatcher = new EventDispatcher($provider);
 * $dispatcher->addMiddleware(new ObservabilityBridge(metrics: $metrics));
 * $dispatcher->listen(OrderPlaced::class, 'spl_object_id');
 * $dispatcher->dispatch(new OrderPlaced('A-1001'));
 *
 * assert($metrics->names === ['event.listener.invocations', 'event.listener.duration']);
 * ```
 *
 * References: ADR-005, ADR-011; Spec V4.3.3 §31. ARFA 1.3 P5: every listener
 * invocation is observable.
 *
 * @see https://opentelemetry.io/docs/specs/otel/trace/api/#span
 *
 * @api
 */
final readonly class ObservabilityBridge implements ListenerMiddleware
{
    public function __construct(
        private ?object $tracer = null,
        private ?object $metrics = null,
    ) {
        if ($tracer !== null && !method_exists($tracer, 'startSpan')) {
            throw MiddlewareException::tracerWithoutStartSpan(self::class);
        }
        if ($metrics !== null && (!method_exists($metrics, 'increment') || !method_exists($metrics, 'histogram'))) {
            throw MiddlewareException::metricsWithoutIncrementAndHistogram(self::class);
        }
    }

    public function process(object $event, string $listener, \Closure $next): void
    {
        $labels = ['event' => $event::class, 'listener' => $listener];
        $span = $this->startSpan($labels);
        $start = hrtime(true);
        $error = null;

        try {
            $next($event);
        } catch (\Throwable $e) {
            $error = $e;

            throw $e;
        } finally {
            $this->record(labels: $labels, durationMs: (float) (hrtime(true) - $start) / 1e6, failed: $error !== null);
            if ($span !== null) {
                $this->endSpan($span, $error);
            }
        }
    }

    /**
     * @param array{event: string, listener: string} $labels
     */
    private function startSpan(array $labels): ?object
    {
        $tracer = $this->tracer;

        if ($tracer === null) {
            return null;
        }
        assert(method_exists($tracer, 'startSpan'), 'validated in the constructor');

        $span = $tracer->startSpan('event.listener', [
            'event.class' => $labels['event'],
            'listener.name' => $labels['listener'],
        ]);

        if (!is_object($span) || !method_exists($span, 'end')) {
            throw UnexpectedResultException::spanWithoutEnd(self::class);
        }

        return $span;
    }

    private function endSpan(object $span, ?\Throwable $error): void
    {
        if ($error !== null && method_exists($span, 'recordException')) {
            $span->recordException($error);
        }

        if (method_exists($span, 'setStatus')) {
            $error === null ? $span->setStatus('ok') : $span->setStatus('error', $error->getMessage());
        }

        assert(method_exists($span, 'end'), 'validated in startSpan()');
        $span->end();
    }

    /**
     * @param array{event: string, listener: string} $labels
     */
    private function record(array $labels, float $durationMs, bool $failed): void
    {
        $metrics = $this->metrics;

        if ($metrics === null) {
            return;
        }
        assert(
            method_exists($metrics, 'increment') && method_exists($metrics, 'histogram'),
            'validated in the constructor',
        );

        $metrics->increment('event.listener.invocations', $labels);
        $metrics->histogram('event.listener.duration', $durationMs, $labels);

        if ($failed) {
            $metrics->increment('event.listener.errors', $labels);
        }
    }
}
