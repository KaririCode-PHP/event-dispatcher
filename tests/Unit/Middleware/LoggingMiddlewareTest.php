<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Unit\Middleware;

use KaririCode\EventDispatcher\Middleware\LoggingMiddleware;
use KaririCode\EventDispatcher\Tests\Fixtures\GenericEvent;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;

final class LoggingMiddlewareTest extends TestCase
{
    public function testLogsDispatchStartAndCompletion(): void
    {
        $logger = $this->createMock(LoggerInterface::class);

        $logger->expects(self::exactly(2))
            ->method('log')
            ->willReturnCallback(function (string $level, string $message, array $context): void {
                self::assertSame('debug', $level);
                self::assertArrayHasKey('event', $context);
                self::assertArrayHasKey('listener', $context);
            });

        $middleware = new LoggingMiddleware($logger);
        $middleware->process(new GenericEvent(), 'TestListener', static function (object $e): void {
        });
    }

    public function testLogsErrorOnFailure(): void
    {
        $logger = $this->createMock(LoggerInterface::class);

        $logCalls = [];
        $logger->method('log')
            ->willReturnCallback(function (string $level, string $message, array $context) use (&$logCalls): void {
                $logCalls[] = ['level' => $level, 'message' => $message, 'context' => $context];
            });

        $middleware = new LoggingMiddleware($logger);

        try {
            $middleware->process(new GenericEvent(), 'FailListener', static function (): void {
                throw new \RuntimeException('kaboom');
            });
        } catch (\RuntimeException) {
        }

        // First call: dispatch start (debug), second: failure (error)
        self::assertCount(2, $logCalls);
        self::assertSame('error', $logCalls[1]['level']);
        self::assertArrayHasKey('error', $logCalls[1]['context']);
        self::assertSame('kaboom', $logCalls[1]['context']['error']);
    }

    public function testExceptionIsRethrown(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->method('log');

        $middleware = new LoggingMiddleware($logger);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('rethrown');

        $middleware->process(new GenericEvent(), 'X', static function (): void {
            throw new \RuntimeException('rethrown');
        });
    }

    /**
     * @return AbstractLogger&object{records: list<array{mixed, string, array<string, mixed>}>}
     */
    private function spyLogger(): AbstractLogger
    {
        return new class () extends AbstractLogger {
            /** @var list<array{mixed, string, array<string, mixed>}> */
            public array $records = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->records[] = [$level, (string) $message, $context];
            }
        };
    }

    public function testRecordsCarryEventListenerAndDuration(): void
    {
        $logger = $this->spyLogger();

        (new LoggingMiddleware($logger))->process(new GenericEvent(), 'App\L::h', static function (): void {
        });

        self::assertCount(2, $logger->records);
        [$level, $message, $context] = $logger->records[1];
        self::assertSame(LogLevel::DEBUG, $level);
        self::assertSame('Listener completed', $message);
        self::assertSame(GenericEvent::class, $context['event']);
        self::assertSame('App\L::h', $context['listener']);
        self::assertIsFloat($context['duration_ms']);
        self::assertGreaterThanOrEqual(0.0, $context['duration_ms']);
        self::assertLessThan(60_000.0, $context['duration_ms']);
    }

    public function testFailureRecordCarriesErrorDetails(): void
    {
        $logger = $this->spyLogger();

        try {
            (new LoggingMiddleware($logger, errorLevel: LogLevel::CRITICAL))
                ->process(new GenericEvent(), 'App\L::h', static function (): never {
                    throw new \DomainException('boom');
                });
        } catch (\DomainException) {
        }

        [$level, $message, $context] = $logger->records[1];
        self::assertSame(LogLevel::CRITICAL, $level);
        self::assertSame('Listener failed', $message);
        self::assertSame(GenericEvent::class, $context['event']);
        self::assertSame('App\L::h', $context['listener']);
        self::assertSame('boom', $context['error']);
        self::assertSame(\DomainException::class, $context['error_class']);
        self::assertGreaterThanOrEqual(0.0, $context['duration_ms']);
        self::assertLessThan(60_000.0, $context['duration_ms']);
    }
}
