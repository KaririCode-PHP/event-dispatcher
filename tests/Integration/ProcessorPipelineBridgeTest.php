<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Integration;

use KaririCode\EventDispatcher\Exception\EdCode;
use KaririCode\EventDispatcher\Exception\UnexpectedResultException;
use KaririCode\EventDispatcher\Integration\ProcessorPipelineBridge;
use KaririCode\EventDispatcher\Tests\Fixture\CallbackProcessor;
use KaririCode\EventDispatcher\Tests\Fixture\GenericEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProcessorPipelineBridge::class)]
final class ProcessorPipelineBridgeTest extends TestCase
{
    /** @param \Closure(mixed): mixed $processor */
    private function createMockPipeline(\Closure $processor): CallbackProcessor
    {
        return new CallbackProcessor($processor);
    }

    #[Test]
    public function preProcessTransformsEventBeforeListener(): void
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

    #[Test]
    public function postProcessRunsAfterListener(): void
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

    #[Group('fail-closed')]
    #[Test]
    public function pipelineReturningDifferentEventIsRejected(): void
    {
        $pipeline = $this->createMockPipeline(static fn() => new GenericEvent());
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
            self::fail('Expected UnexpectedResultException');
        } catch (UnexpectedResultException $e) {
            self::assertSame(EdCode::EventSubstituted, $e->errorCode);
        }

        self::assertFalse($listenerCalled, 'listener must not receive a substituted event');
    }

    #[Test]
    public function preProcessRunsOncePerEventInstance(): void
    {
        $runs = 0;
        $pipeline = $this->createMockPipeline(static function (object $event) use (&$runs): object {
            ++$runs;

            return $event;
        });
        $bridge = new ProcessorPipelineBridge($pipeline, preProcess: true);
        $event = new GenericEvent();

        $bridge->process($event, 'A', static function (): void {});
        $bridge->process($event, 'B', static function (): void {});
        $bridge->process(new GenericEvent(), 'A', static function (): void {});

        self::assertSame(2, $runs);
    }

    #[Test]
    public function preProcessingIsTheDefault(): void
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
