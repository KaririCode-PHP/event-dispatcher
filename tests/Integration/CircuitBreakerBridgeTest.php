<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Integration;

use KaririCode\EventDispatcher\Exception\IntegrationException;
use KaririCode\EventDispatcher\Integration\CircuitBreakerBridge;
use KaririCode\EventDispatcher\Tests\Fixtures\GenericEvent;
use PHPUnit\Framework\TestCase;

final class CircuitBreakerBridgeTest extends TestCase
{
    /**
     * Simulates the KaririCode\CircuitBreaker\Contract\CircuitBreaker interface.
     */
    private function createMockCircuit(bool $available): object
    {
        return new class ($available) {
            public int $callCount = 0;
            public bool $lastCallSucceeded = false;

            public function __construct(
                private readonly bool $available,
            ) {
            }

            public function isAvailable(): bool
            {
                return $this->available;
            }

            public function call(callable $operation): mixed
            {
                ++$this->callCount;

                try {
                    $result = $operation();
                    $this->lastCallSucceeded = true;

                    return $result;
                } catch (\Throwable $e) {
                    $this->lastCallSucceeded = false;

                    throw $e;
                }
            }

            public function getState(): string
            {
                return $this->available ? 'closed' : 'open';
            }

            public function reset(): void
            {
            }

            public function getName(): string
            {
                return 'test-circuit';
            }
        };
    }

    public function testDelegatesToCircuitBreakerOnSuccess(): void
    {
        $circuit = $this->createMockCircuit(available: true);

        $bridge = new CircuitBreakerBridge(
            circuitResolver: static fn () => $circuit,
        );

        $called = false;
        $bridge->process(
            new GenericEvent(),
            'TestListener',
            static function () use (&$called): void {
                $called = true;
            },
        );

        self::assertTrue($called);
        self::assertSame(1, $circuit->callCount);
        self::assertTrue($circuit->lastCallSucceeded);
    }

    public function testSkipsSilentlyWhenCircuitOpen(): void
    {
        $circuit = $this->createMockCircuit(available: false);

        $bridge = new CircuitBreakerBridge(
            circuitResolver: static fn () => $circuit,
            silentOnOpen: true,
        );

        $called = false;
        $bridge->process(
            new GenericEvent(),
            'TestListener',
            static function () use (&$called): void {
                $called = true;
            },
        );

        self::assertFalse($called);
        self::assertSame(0, $circuit->callCount);
    }

    public function testThrowsWhenCircuitOpenAndNotSilent(): void
    {
        $circuit = $this->createMockCircuit(available: false);

        $bridge = new CircuitBreakerBridge(
            circuitResolver: static fn () => $circuit,
            silentOnOpen: false,
        );

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Circuit breaker for listener [TestListener] is open');

        $bridge->process(
            new GenericEvent(),
            'TestListener',
            static function (): void {
            },
        );
    }

    public function testPropagatesListenerException(): void
    {
        $circuit = $this->createMockCircuit(available: true);

        $bridge = new CircuitBreakerBridge(
            circuitResolver: static fn () => $circuit,
        );

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('listener failed');

        $bridge->process(
            new GenericEvent(),
            'TestListener',
            static function (): never {
                throw new \RuntimeException('listener failed');
            },
        );
    }

    public function testResolvesCircuitPerListenerName(): void
    {
        $circuits = [];

        $bridge = new CircuitBreakerBridge(
            circuitResolver: function (string $name) use (&$circuits) {
                if (!isset($circuits[$name])) {
                    $circuits[$name] = $this->createMockCircuit(available: true);
                }

                return $circuits[$name];
            },
        );

        $bridge->process(new GenericEvent(), 'ListenerA', static function (): void {
        });
        $bridge->process(new GenericEvent(), 'ListenerB', static function (): void {
        });
        $bridge->process(new GenericEvent(), 'ListenerA', static function (): void {
        });

        self::assertCount(2, $circuits);
        self::assertSame(2, $circuits['ListenerA']->callCount);
        self::assertSame(1, $circuits['ListenerB']->callCount);
    }

    public function testOpenCircuitRaisesDomainExceptionWithCode(): void
    {
        $bridge = new CircuitBreakerBridge(
            circuitResolver: fn (string $name): object => $this->createMockCircuit(available: false),
            silentOnOpen: false,
        );

        try {
            $bridge->process(new GenericEvent(), 'L::h', static function (): void {
            });
            self::fail('Expected IntegrationException');
        } catch (IntegrationException $e) {
            self::assertSame(IntegrationException::CIRCUIT_OPEN, $e->getCode());
            self::assertStringContainsString('L::h', $e->getMessage());
        }
    }

    public function testIncompatibleCircuitIsReported(): void
    {
        $bridge = new CircuitBreakerBridge(static fn (string $name): object => new \stdClass());

        $this->expectException(IntegrationException::class);
        $this->expectExceptionCode(IntegrationException::INCOMPATIBLE_COLLABORATOR);

        $bridge->process(new GenericEvent(), 'L', static function (): void {
        });
    }

    public function testOpenCircuitIsSilentByDefault(): void
    {
        $called = false;
        $bridge = new CircuitBreakerBridge(fn (string $name): object => $this->createMockCircuit(available: false));

        $bridge->process(new GenericEvent(), 'L', static function () use (&$called): void {
            $called = true;
        });

        self::assertFalse($called);
    }

    public function testCircuitWithoutCallIsReported(): void
    {
        $bridge = new CircuitBreakerBridge(static fn (string $name): object => new class () {
            public function isAvailable(): bool
            {
                return true;
            }
        });

        $this->expectException(IntegrationException::class);
        $this->expectExceptionCode(IntegrationException::INCOMPATIBLE_COLLABORATOR);

        $bridge->process(new GenericEvent(), 'L', static function (): void {
        });
    }

    public function testResolverReturningNonObjectIsReported(): void
    {
        $bridge = new CircuitBreakerBridge(static fn (string $name): mixed => null);

        $this->expectException(IntegrationException::class);
        $this->expectExceptionCode(IntegrationException::INCOMPATIBLE_COLLABORATOR);

        $bridge->process(new GenericEvent(), 'L', static function (): void {
        });
    }
}
