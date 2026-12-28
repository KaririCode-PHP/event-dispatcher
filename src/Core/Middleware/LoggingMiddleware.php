<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Core\Middleware;

use KaririCode\EventDispatcher\Contract\ListenerMiddleware;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;

/**
 * Listener middleware that logs each invocation's start, completion and
 * failure through PSR-3.
 *
 * Start and completion log at DEBUG and failures at ERROR, unless other
 * levels are given; failures carry the error class and message.
 *
 * Preconditions: the levels are PSR-3 LogLevel values.
 *
 * Thread-safety: holds no state; the logger keeps its own.
 *
 * Side effects: writes two log records per invocation and rethrows the
 * listener's throwable.
 *
 * Example:
 *
 * ```php
 * use KaririCode\EventDispatcher\Core\EventDispatcher;
 * use KaririCode\EventDispatcher\Core\ListenerProvider;
 * use KaririCode\EventDispatcher\Core\Middleware\LoggingMiddleware;
 * use Psr\Log\AbstractLogger;
 *
 * final class OrderPlaced
 * {
 *     public function __construct(public string $orderId) {}
 * }
 *
 * $logger = new class extends AbstractLogger {
 *     public array $levels = [];
 *     public function log($level, string|Stringable $message, array $context = []): void
 *     {
 *         $this->levels[] = $level;
 *     }
 * };
 * $provider = new ListenerProvider();
 * $dispatcher = new EventDispatcher($provider);
 * $dispatcher->addMiddleware(new LoggingMiddleware($logger, successLevel: 'info'));
 * $dispatcher->listen(OrderPlaced::class, 'spl_object_id');
 * $dispatcher->dispatch(new OrderPlaced('A-1001'));
 *
 * assert($logger->levels === ['info', 'info']);   // started and completed
 * ```
 *
 * References: ADR-002; Spec V4.3.3 §23, §31; PSR-3. ARFA 1.3 P5: listener
 * outcomes are logged.
 *
 * @see https://www.php-fig.org/psr/psr-3/
 *
 * @api
 */
final class LoggingMiddleware implements ListenerMiddleware
{
    public function __construct(
        private readonly LoggerInterface $logger,
        private readonly string $successLevel = LogLevel::DEBUG,
        private readonly string $errorLevel = LogLevel::ERROR,
    ) {}

    public function process(object $event, string $listener, \Closure $next): void
    {
        $eventClass = $event::class;

        $this->logger->log(level: $this->successLevel, message: 'Dispatching to listener', context: [
            'event' => $eventClass,
            'listener' => $listener,
        ]);

        $start = hrtime(true);

        try {
            $next($event);
            $durationMs = (float) (hrtime(true) - $start) / 1e6;

            $this->logger->log(level: $this->successLevel, message: 'Listener completed', context: [
                'event' => $eventClass,
                'listener' => $listener,
                'duration_ms' => round($durationMs, 3),
            ]);
        } catch (\Throwable $e) {
            $durationMs = (float) (hrtime(true) - $start) / 1e6;

            $this->logger->log(level: $this->errorLevel, message: 'Listener failed', context: [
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
