<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Integration;

use KaririCode\EventDispatcher\Contract\ListenerMiddleware;
use KaririCode\EventDispatcher\Exception\IntegrationException;

/**
 * Traces and measures every listener invocation (kariricode/observability).
 *
 * Duck-typed against the KaririCode tracing contract, which follows the
 * OpenTelemetry API:
 *   tracer  → startSpan(string $name, array $attributes): Span
 *   span    → end() (required); setStatus(string $code, string $message)
 *             and recordException(\Throwable) are used when present
 *   metrics → increment(string $name, array $labels),
 *             histogram(string $name, float $value, array $labels)
 *
 * Spans are named "event.listener" and carry the event class and the
 * listener name as attributes: OpenTelemetry asks for low-cardinality
 * span names, and before 4.1.0 the listener name was part of the span
 * name. The span is always ended — 4.0.x called a non-existent
 * `$tracer->endSpan()`, which failed with the ecosystem tracer.
 *
 * Metrics: event.listener.invocations, event.listener.duration (ms),
 * event.listener.errors; labels `event` and `listener`.
 *
 * ARFA 1.3 P5 (Continuous Observability). Spec V4.0: integration
 * without duplication, collaborators validated on construction.
 *
 * @see https://opentelemetry.io/docs/specs/otel/trace/api/#span
 *
 * @package KaririCode\EventDispatcher\Integration
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @license MIT
 * @since   4.0.0
 */
final readonly class ObservabilityBridge implements ListenerMiddleware
{
    public function __construct(
        private ?object $tracer = null,
        private ?object $metrics = null,
    ) {
        if ($tracer !== null && !method_exists($tracer, 'startSpan')) {
            throw IntegrationException::incompatibleCollaborator(
                self::class,
                'tracer',
                'startSpan(string $name, array $attributes)',
            );
        }
        if ($metrics !== null && (!method_exists($metrics, 'increment') || !method_exists($metrics, 'histogram'))) {
            throw IntegrationException::incompatibleCollaborator(
                self::class,
                'metrics collector',
                'increment(string, array) and histogram(string, float, array)',
            );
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
            $this->record($labels, (float) (hrtime(true) - $start) / 1e6, $error !== null);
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
            throw IntegrationException::unexpectedResult(self::class, 'a span exposing end()');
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
