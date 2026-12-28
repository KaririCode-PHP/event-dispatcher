<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Integration;

use KaririCode\EventDispatcher\Exception\EdCode;
use KaririCode\EventDispatcher\Exception\IntegrationException;
use KaririCode\EventDispatcher\Exception\MiddlewareException;
use KaririCode\EventDispatcher\Integration\CircuitBreakerBridge;
use KaririCode\EventDispatcher\Tests\Fixture\FakeCircuit;
use KaririCode\EventDispatcher\Tests\Fixture\GenericEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(CircuitBreakerBridge::class)]
final class CircuitBreakerBridgeTest extends TestCase
{
    #[Test]
    public function delegatesToCircuitBreakerOnSuccess(): void
    {
        $circuit = new FakeCircuit();
        $bridge = new CircuitBreakerBridge(static fn(string $name): FakeCircuit => $circuit);

        $called = false;
        $bridge->process(new GenericEvent(), 'TestListener', static function () use (&$called): void {
            $called = true;
        });

        self::assertTrue($called);
        self::assertSame(1, $circuit->callCount);
        self::assertTrue($circuit->lastCallSucceeded);
    }

    #[Group('fail-closed')]
    #[Test]
    public function skipsSilentlyWhenCircuitOpen(): void
    {
        $circuit = new FakeCircuit(open: true);
        $bridge = new CircuitBreakerBridge(static fn(string $name): FakeCircuit => $circuit, silentOnOpen: true);

        $called = false;
        $bridge->process(new GenericEvent(), 'TestListener', static function () use (&$called): void {
            $called = true;
        });

        self::assertFalse($called);
        self::assertSame(0, $circuit->callCount);
    }

    #[Test]
    public function openCircuitIsSilentByDefault(): void
    {
        $called = false;
        $bridge = new CircuitBreakerBridge(static fn(string $name): FakeCircuit => new FakeCircuit(open: true));

        $bridge->process(new GenericEvent(), 'L', static function () use (&$called): void {
            $called = true;
        });

        self::assertFalse($called);
    }

    #[Group('fail-closed')]
    #[Test]
    public function openCircuitThrowsWhenNotSilent(): void
    {
        $bridge = new CircuitBreakerBridge(static fn(string $name): FakeCircuit => new FakeCircuit(open: true), silentOnOpen: false);

        try {
            $bridge->process(new GenericEvent(), 'L::h', static function (): void {});
            self::fail('Expected IntegrationException');
        } catch (IntegrationException $e) {
            self::assertSame(EdCode::CircuitOpen->value, $e->getCode());
            self::assertStringContainsString('L::h', $e->getMessage());
        }
    }

    #[Test]
    public function propagatesListenerExceptionAfterTheCircuitRecordedIt(): void
    {
        $circuit = new FakeCircuit();
        $bridge = new CircuitBreakerBridge(static fn(string $name): FakeCircuit => $circuit);

        try {
            $bridge->process(new GenericEvent(), 'TestListener', static function (): never {
                throw new \RuntimeException('listener failed');
            });
            self::fail('Expected the listener exception');
        } catch (\RuntimeException $e) {
            self::assertSame('listener failed', $e->getMessage());
        }

        self::assertSame(1, $circuit->callCount);
        self::assertFalse($circuit->lastCallSucceeded);
    }

    #[Test]
    public function resolvesCircuitPerListenerName(): void
    {
        $circuits = [];
        $bridge = new CircuitBreakerBridge(static function (string $name) use (&$circuits): FakeCircuit {
            return $circuits[$name] ??= new FakeCircuit();
        });

        $bridge->process(new GenericEvent(), 'ListenerA', static function (): void {});
        $bridge->process(new GenericEvent(), 'ListenerB', static function (): void {});
        $bridge->process(new GenericEvent(), 'ListenerA', static function (): void {});

        self::assertCount(2, $circuits);
        self::assertSame(2, $circuits['ListenerA']->callCount);
        self::assertSame(1, $circuits['ListenerB']->callCount);
    }

    #[Group('fail-closed')]
    #[Test]
    public function aResolverReturningSomethingElseIsReported(): void
    {
        $bridge = new CircuitBreakerBridge(static fn(string $name): object => new \stdClass());

        $this->expectException(MiddlewareException::class);
        $this->expectExceptionCode(EdCode::IncompatibleCollaborator->value);
        $this->expectExceptionMessage('requires a circuit providing');

        $bridge->process(new GenericEvent(), 'L', static function (): void {});
    }
}
