<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Integration;

use KaririCode\EventDispatcher\Exception\IntegrationException;
use KaririCode\EventDispatcher\Integration\ProcessorPipelineBridge;
use KaririCode\EventDispatcher\Tests\Fixtures\GenericEvent;
use PHPUnit\Framework\TestCase;

final class ProcessorPipelineBridgeTest extends TestCase
{
    private function createMockPipeline(callable $processor): object
    {
        return new class ($processor) {
            public function __construct(private readonly \Closure $processor)
            {
            }

            public function process(mixed $input): mixed
            {
                return ($this->processor)($input);
            }
        };
    }

    public function testPreProcessTransformsEventBeforeListener(): void
    {
        $pipeline = $this->createMockPipeline(static function (GenericEvent $event): GenericEvent {
            $event->handled = true; // Pipeline "enriches" the event

            return $event;
        });

        $bridge = new ProcessorPipelineBridge($pipeline, preProcess: true);

        $receivedHandled = null;
        $bridge->process(
            new GenericEvent(),
            'TestListener',
            static function (object $event) use (&$receivedHandled): void {
                $receivedHandled = $event->handled;
            },
        );

        // Listener received the pre-processed event
        self::assertTrue($receivedHandled);
    }

    public function testPostProcessRunsAfterListener(): void
    {
        $order = [];

        $pipeline = $this->createMockPipeline(static function (object $event) use (&$order): object {
            $order[] = 'pipeline';

            return $event;
        });

        $bridge = new ProcessorPipelineBridge($pipeline, preProcess: false);

        $bridge->process(
            new GenericEvent(),
            'TestListener',
            static function () use (&$order): void {
                $order[] = 'listener';
            },
        );

        self::assertSame(['listener', 'pipeline'], $order);
    }

    public function testPipelineReturningDifferentEventIsRejected(): void
    {
        $pipeline = $this->createMockPipeline(static fn () => new GenericEvent());
        $bridge = new ProcessorPipelineBridge($pipeline, preProcess: true);
        $listenerCalled = false;

        try {
            $bridge->process(
                new GenericEvent(),
                'TestListener',
                static function () use (&$listenerCalled): void {
                    $listenerCalled = true;
                },
            );
            self::fail('Expected IntegrationException');
        } catch (IntegrationException $e) {
            self::assertSame(IntegrationException::EVENT_SUBSTITUTED, $e->getCode());
        }

        self::assertFalse($listenerCalled, 'listener must not receive a substituted event');
    }

    public function testPreProcessRunsOncePerEventInstance(): void
    {
        $runs = 0;
        $pipeline = $this->createMockPipeline(static function (object $event) use (&$runs): object {
            ++$runs;

            return $event;
        });
        $bridge = new ProcessorPipelineBridge($pipeline, preProcess: true);
        $event = new GenericEvent();

        $bridge->process($event, 'A', static function (): void {
        });
        $bridge->process($event, 'B', static function (): void {
        });
        $bridge->process(new GenericEvent(), 'A', static function (): void {
        });

        self::assertSame(2, $runs);
    }

    public function testPipelineWithoutProcessMethodIsRejected(): void
    {
        $this->expectException(IntegrationException::class);
        $this->expectExceptionCode(IntegrationException::INCOMPATIBLE_COLLABORATOR);

        new ProcessorPipelineBridge(new \stdClass());
    }

    public function testPreProcessingIsTheDefault(): void
    {
        $order = [];
        $pipeline = $this->createMockPipeline(static function (object $event) use (&$order): object {
            $order[] = 'pipeline';

            return $event;
        });

        (new ProcessorPipelineBridge($pipeline))->process(new GenericEvent(), 'L', static function () use (&$order): void {
            $order[] = 'listener';
        });

        self::assertSame(['pipeline', 'listener'], $order);
    }
}
