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
 * collaborators are duck-typed after the OpenTelemetry API (ADR-011). Two
 * shapes are accepted:
 *
 * - the tracer and the metrics of kariricode/observability 4.0 or later, as they are;
 * - `startSpan(string $name, array $attributes)` on the tracer, `end()` on the
 *   span (`setStatus()` and `recordException()` when present), and
 *   `increment(string, array)` and `histogram(string, float, array)` on the
 *   metrics collector.
 *
 * The span carries the event class and the listener name as attributes, keeping
 * span names low-cardinality. Metrics: event.listener.invocations,
 * event.listener.duration (ms) and event.listener.errors, labelled `event` and
 * `listener`.
 *
 * Preconditions: collaborators with those methods, checked by name on
 * construction (MiddlewareException ED_8153). The declared parameters of
 * startSpan(), increment() and setStatus() tell the two shapes apart; a third
 * shape fails with a TypeError on the first listener call.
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
    /** Whether startSpan() takes the attributes; the span of kariricode/observability takes them later */
    private bool $attributesAtStart;

    /** Whether increment() takes the labels second; kariricode/observability takes the value before them */
    private bool $labelsSecond;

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

        $this->attributesAtStart = $tracer === null || self::takesArray(target: $tracer, method: 'startSpan', position: 1);
        $this->labelsSecond = $metrics === null || self::takesArray(target: $metrics, method: 'increment', position: 1);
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

        $attributes = ['event.class' => $labels['event'], 'listener.name' => $labels['listener']];
        $span = $this->attributesAtStart ? $tracer->startSpan('event.listener', $attributes) : $tracer->startSpan('event.listener');

        if (!is_object($span) || !method_exists($span, 'end')) {
            throw UnexpectedResultException::spanWithoutEnd(self::class);
        }

        if (!$this->attributesAtStart && method_exists($span, 'setAttribute')) {
            foreach ($attributes as $name => $value) {
                $span->setAttribute($name, $value);
            }
        }

        return $span;
    }

    private function endSpan(object $span, ?\Throwable $error): void
    {
        if ($error !== null && method_exists($span, 'recordException')) {
            $span->recordException($error);
        }

        if (method_exists($span, 'setStatus')) {
            $error === null ? $span->setStatus(self::status($span, 'Ok')) : $span->setStatus(self::status($span, 'Error'), $error->getMessage());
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

        $this->count(metrics: $metrics, name: 'event.listener.invocations', labels: $labels);
        $metrics->histogram('event.listener.duration', $durationMs, $labels);

        if ($failed) {
            $this->count(metrics: $metrics, name: 'event.listener.errors', labels: $labels);
        }
    }

    /**
     * @param array{event: string, listener: string} $labels
     */
    private function count(object $metrics, string $name, array $labels): void
    {
        assert(method_exists($metrics, 'increment'), 'validated in the constructor');

        $this->labelsSecond ? $metrics->increment($name, $labels) : $metrics->increment($name, 1.0, $labels);
    }

    /** The status in the type that the span takes: a case of its own enum, or text. */
    private static function status(object $span, string $case): string|\UnitEnum
    {
        $type = ((new \ReflectionMethod($span, 'setStatus'))->getParameters()[0] ?? null)?->getType();
        $enum = $type instanceof \ReflectionNamedType ? $type->getName() : '';

        return enum_exists($enum) && (new \ReflectionEnum($enum))->hasCase($case)
            ? (new \ReflectionEnum($enum))->getCase($case)->getValue()
            : strtolower($case);
    }

    /** Whether the parameter at the position can hold an array; one that is missing or has no type can. */
    private static function takesArray(object $target, string $method, int $position): bool
    {
        $type = ((new \ReflectionMethod($target, $method))->getParameters()[$position] ?? null)?->getType();

        return $type === null || preg_match('/(?<![\\\\\\w])(?:array|iterable|mixed)(?!\\w)/', (string) $type) === 1;
    }
}
