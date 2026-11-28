<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Middleware;

use KaririCode\EventDispatcher\Contract\ListenerMiddleware;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;

/**
 * Logs listener invocation start, completion, and failure.
 *
 * Uses PSR-3 LoggerInterface. Default log levels:
 *   - Dispatch start: DEBUG
 *   - Dispatch success: DEBUG
 *   - Dispatch failure: ERROR
 *
 * ARFA 1.3 P5 (Continuous Observability). Spec V4.0: PSR-3 collaborator,
 * throwables always rethrown.
 *
 * @see https://www.php-fig.org/psr/psr-3/
 *
 * @package KaririCode\EventDispatcher\Middleware
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @license MIT
 * @since   4.0.0
 */
final class LoggingMiddleware implements ListenerMiddleware
{
    public function __construct(
        private readonly LoggerInterface $logger,
        private readonly string $successLevel = LogLevel::DEBUG,
        private readonly string $errorLevel = LogLevel::ERROR,
    ) {
    }

    public function process(object $event, string $listener, \Closure $next): void
    {
        $eventClass = $event::class;

        $this->logger->log($this->successLevel, 'Dispatching to listener', [
            'event' => $eventClass,
            'listener' => $listener,
        ]);

        $start = hrtime(true);

        try {
            $next($event);
            $durationMs = (float) (hrtime(true) - $start) / 1e6;

            $this->logger->log($this->successLevel, 'Listener completed', [
                'event' => $eventClass,
                'listener' => $listener,
                'duration_ms' => round($durationMs, 3),
            ]);
        } catch (\Throwable $e) {
            $durationMs = (float) (hrtime(true) - $start) / 1e6;

            $this->logger->log($this->errorLevel, 'Listener failed', [
                'event' => $eventClass,
                'listener' => $listener,
                'duration_ms' => round($durationMs, 3),
                'error' => $e->getMessage(),
                'error_class' => $e::class,
            ]);

            throw $e;
        }
    }
}
