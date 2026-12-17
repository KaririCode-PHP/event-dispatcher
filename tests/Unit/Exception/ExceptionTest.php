<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Unit\Exception;

use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\ContainerFailure;
use KaririCode\Contract\Exception\Protocol;
use KaririCode\Contract\Exception\Runtime;
use KaririCode\EventDispatcher\Exception\EdCode;
use KaririCode\EventDispatcher\Exception\EventDispatcherException;
use KaririCode\EventDispatcher\Exception\IntegrationException;
use KaririCode\EventDispatcher\Exception\InvalidListenerException;
use KaririCode\EventDispatcher\Exception\ListenerResolutionException;
use KaririCode\EventDispatcher\Exception\MiddlewareException;
use KaririCode\EventDispatcher\Exception\ProviderException;
use KaririCode\EventDispatcher\Exception\UnexpectedResultException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(InvalidListenerException::class)]
#[CoversClass(ProviderException::class)]
#[CoversClass(ListenerResolutionException::class)]
#[CoversClass(MiddlewareException::class)]
#[CoversClass(IntegrationException::class)]
#[CoversClass(UnexpectedResultException::class)]
#[CoversClass(EdCode::class)]
final class ExceptionTest extends TestCase
{
    /**
     * Every factory, with its code, its family and its whole message.
     *
     * @return iterable<string, array{0: \Closure(): EventDispatcherException, 1: EdCode, 2: class-string, 3: string}>
     */
    public static function factories(): iterable
    {
        yield 'notCallable' => [static fn(): EventDispatcherException => InvalidListenerException::notCallable(42), EdCode::ListenerNotCallable, Configuration::class, "A listener of type 'int' is not callable"];
        yield 'invalidMethod' => [static fn(): EventDispatcherException => InvalidListenerException::invalidMethod('App\\L', 'run'), EdCode::InvalidListenerMethod, Configuration::class, "Listener 'App\\L::run' is not a public callable method"];
        yield 'classNotFound' => [static fn(): EventDispatcherException => InvalidListenerException::classNotFound('App\\Missing'), EdCode::ListenerClassNotFound, Configuration::class, "Listener class 'App\\Missing' does not exist"];
        yield 'notASubscriber' => [static fn(): EventDispatcherException => InvalidListenerException::notASubscriber('App\\S'), EdCode::NotASubscriber, Configuration::class, "Class 'App\\S' does not implement EventSubscriber"];
        yield 'invalidSubscription' => [
            static fn(): EventDispatcherException => InvalidListenerException::invalidSubscription('App\\S', 'App\\E'),
            EdCode::InvalidSubscription,
            Configuration::class,
            "Subscriber 'App\\S' declares an invalid binding for 'App\\E': expected 'method', ['method', int] or [['method', int], ...]",
        ];
        yield 'resolutionFailed' => [static fn(): EventDispatcherException => ListenerResolutionException::resolutionFailed('svc', new \LogicException('root cause')), EdCode::ListenerResolutionFailed, ContainerFailure::class, "The container failed to build listener service 'svc'"];
        yield 'invalidPattern' => [static fn(): EventDispatcherException => ProviderException::invalidPattern(), EdCode::InvalidPattern, Configuration::class, "Invalid wildcard pattern: expected a type-name prefix followed by a single trailing '*'"];
        yield 'registrationNotSupported' => [
            static fn(): EventDispatcherException => ProviderException::registrationNotSupported('App\\P'),
            EdCode::RegistrationNotSupported,
            Configuration::class,
            "Provider 'App\\P' does not support listener registration; register listeners on the provider directly or use a Contract\\ListenerProvider",
        ];
        yield 'invalidConfiguration' => [static fn(): EventDispatcherException => ProviderException::invalidConfiguration('listeners.X.0', 'a service'), EdCode::InvalidConfiguration, Configuration::class, "Invalid listener configuration at 'listeners.X.0': expected a service"];
        yield 'invalidArgument' => [static fn(): EventDispatcherException => MiddlewareException::invalidArgument('M', 'maxAttempts', '>= 1'), EdCode::InvalidMiddlewareArgument, Configuration::class, "Invalid 'maxAttempts' for 'M': expected >= 1"];
        yield 'incompatibleCollaborator' => [static fn(): EventDispatcherException => MiddlewareException::incompatibleCollaborator('B', 'tracer', 'startSpan()'), EdCode::IncompatibleCollaborator, Configuration::class, "'B' requires a tracer providing startSpan()"];
        yield 'circuitOpen' => [static fn(): EventDispatcherException => IntegrationException::circuitOpen('L::h'), EdCode::CircuitOpen, Runtime::class, "The circuit of listener 'L::h' is open"];
        yield 'rateLimitExceeded' => [static fn(): EventDispatcherException => IntegrationException::rateLimitExceeded('L::h', 30), EdCode::RateLimitExceeded, Runtime::class, "The rate limit of listener 'L::h' is spent; retry after 30s"];
        yield 'eventSubstituted' => [
            static fn(): EventDispatcherException => UnexpectedResultException::eventSubstituted('App\\E', 'App\\F'),
            EdCode::EventSubstituted,
            Protocol::class,
            "The pipeline returned 'App\\F' for event 'App\\E'; PSR-14 gives every listener the dispatched instance, so change it in place",
        ];
        yield 'unexpectedResult' => [static fn(): EventDispatcherException => UnexpectedResultException::unexpectedResult('B', 'a span'), EdCode::UnexpectedResult, Protocol::class, "'B' received an unexpected result: expected a span"];
        yield 'listenersNotAnArray' => [static fn(): EventDispatcherException => ProviderException::listenersNotAnArray(), EdCode::InvalidConfiguration, Configuration::class, "Invalid listener configuration at 'listeners': expected an array keyed by event type"];
        yield 'subscribersNotAList' => [static fn(): EventDispatcherException => ProviderException::subscribersNotAList(), EdCode::InvalidConfiguration, Configuration::class, "Invalid listener configuration at 'subscribers': expected a list of subscriber class names"];
        yield 'bindingsNotAList' => [static fn(): EventDispatcherException => ProviderException::bindingsNotAList('listeners.App\\E'), EdCode::InvalidConfiguration, Configuration::class, "Invalid listener configuration at 'listeners.App\\E': expected a list of bindings"];
        yield 'bindingMalformed' => [static fn(): EventDispatcherException => ProviderException::bindingMalformed('listeners.App\\E.0'), EdCode::InvalidConfiguration, Configuration::class, "Invalid listener configuration at 'listeners.App\\E.0': expected ['service' => string, 'method' => ?string, 'priority' => ?int]"];
        yield 'subscriberNotAClassName' => [static fn(): EventDispatcherException => ProviderException::subscriberNotAClassName('subscribers.0'), EdCode::InvalidConfiguration, Configuration::class, "Invalid listener configuration at 'subscribers.0': expected a class name"];
        yield 'argumentBelowMinimum, an integer' => [static fn(): EventDispatcherException => MiddlewareException::argumentBelowMinimum('M', 'maxAttempts', 1), EdCode::InvalidMiddlewareArgument, Configuration::class, "Invalid 'maxAttempts' for 'M': expected >= 1"];
        yield 'argumentBelowMinimum, a float' => [static fn(): EventDispatcherException => MiddlewareException::argumentBelowMinimum('M', 'multiplier', 1.0), EdCode::InvalidMiddlewareArgument, Configuration::class, "Invalid 'multiplier' for 'M': expected >= 1.0"];
        yield 'tracerWithoutStartSpan' => [static fn(): EventDispatcherException => MiddlewareException::tracerWithoutStartSpan('B'), EdCode::IncompatibleCollaborator, Configuration::class, "'B' requires a tracer providing startSpan(string \$name, array \$attributes)"];
        yield 'metricsWithoutIncrementAndHistogram' => [static fn(): EventDispatcherException => MiddlewareException::metricsWithoutIncrementAndHistogram('B'), EdCode::IncompatibleCollaborator, Configuration::class, "'B' requires a metrics collector providing increment(string, array) and histogram(string, float, array)"];
        yield 'notACircuitBreaker' => [static fn(): EventDispatcherException => MiddlewareException::notACircuitBreaker('B'), EdCode::IncompatibleCollaborator, Configuration::class, "'B' requires a circuit providing KaririCode\\Contract\\Resilience\\CircuitBreaker"];
        yield 'spanWithoutEnd' => [static fn(): EventDispatcherException => UnexpectedResultException::spanWithoutEnd('B'), EdCode::UnexpectedResult, Protocol::class, "'B' received an unexpected result: expected a span exposing end()"];
    }

    /**
     * The factory runs inside the test, so its code is covered by it.
     *
     * @param \Closure(): EventDispatcherException $factory
     * @param class-string                          $family
     */
    #[DataProvider('factories')]
    #[Test]
    public function factoryProducesCodeFamilyAndMessage(\Closure $factory, EdCode $code, string $family, string $message): void
    {
        $e = $factory();

        self::assertSame($code, $e->errorCode);
        self::assertSame($code->value, $e->getCode());
        self::assertInstanceOf($family, $e);
        self::assertSame(sprintf('[ED_%d] %s', $code->value, $message), $e->getMessage());
    }

    /**
     * What a handler reads instead of the message (Specification 4.8.1 §8.4; ADR-012).
     *
     * @return iterable<string, array{0: \Closure(): EventDispatcherException, 1: array<string, mixed>}>
     */
    public static function failureData(): iterable
    {
        yield 'notCallable' => [static fn(): EventDispatcherException => InvalidListenerException::notCallable(42), ['listenerType' => 'int']];
        yield 'invalidMethod' => [static fn(): EventDispatcherException => InvalidListenerException::invalidMethod('App\\L', 'run'), ['className' => 'App\\L', 'method' => 'run']];
        yield 'classNotFound' => [static fn(): EventDispatcherException => InvalidListenerException::classNotFound('App\\Missing'), ['className' => 'App\\Missing']];
        yield 'notASubscriber' => [static fn(): EventDispatcherException => InvalidListenerException::notASubscriber('App\\S'), ['className' => 'App\\S']];
        yield 'invalidSubscription' => [static fn(): EventDispatcherException => InvalidListenerException::invalidSubscription('App\\S', 'App\\E'), ['className' => 'App\\S', 'eventName' => 'App\\E']];
        yield 'resolutionFailed' => [static fn(): EventDispatcherException => ListenerResolutionException::resolutionFailed('svc', new \LogicException('root cause')), ['serviceId' => 'svc']];
        yield 'invalidPattern' => [static fn(): EventDispatcherException => ProviderException::invalidPattern(), []];
        yield 'registrationNotSupported' => [static fn(): EventDispatcherException => ProviderException::registrationNotSupported('App\\P'), ['providerClass' => 'App\\P']];
        yield 'listenersNotAnArray' => [static fn(): EventDispatcherException => ProviderException::listenersNotAnArray(), ['path' => 'listeners']];
        yield 'subscribersNotAList' => [static fn(): EventDispatcherException => ProviderException::subscribersNotAList(), ['path' => 'subscribers']];
        yield 'bindingsNotAList' => [static fn(): EventDispatcherException => ProviderException::bindingsNotAList('listeners.App\\E'), ['path' => 'listeners.App\\E']];
        yield 'bindingMalformed' => [static fn(): EventDispatcherException => ProviderException::bindingMalformed('listeners.App\\E.0'), ['path' => 'listeners.App\\E.0']];
        yield 'subscriberNotAClassName' => [static fn(): EventDispatcherException => ProviderException::subscriberNotAClassName('subscribers.0'), ['path' => 'subscribers.0']];
        yield 'invalidConfiguration (deprecated)' => [static fn(): EventDispatcherException => ProviderException::invalidConfiguration('listeners.X.0', 'a service'), ['path' => 'listeners.X.0']];
        yield 'argumentBelowMinimum' => [static fn(): EventDispatcherException => MiddlewareException::argumentBelowMinimum('M', 'multiplier', 1.0), ['middleware' => 'M', 'argument' => 'multiplier', 'minimum' => 1.0]];
        yield 'invalidArgument (deprecated)' => [static fn(): EventDispatcherException => MiddlewareException::invalidArgument('M', 'maxAttempts', '>= 1'), ['middleware' => 'M', 'argument' => 'maxAttempts']];
        yield 'tracerWithoutStartSpan' => [static fn(): EventDispatcherException => MiddlewareException::tracerWithoutStartSpan('B'), ['middleware' => 'B', 'role' => 'tracer']];
        yield 'metricsWithoutIncrementAndHistogram' => [static fn(): EventDispatcherException => MiddlewareException::metricsWithoutIncrementAndHistogram('B'), ['middleware' => 'B', 'role' => 'metrics collector']];
        yield 'notACircuitBreaker' => [static fn(): EventDispatcherException => MiddlewareException::notACircuitBreaker('B'), ['middleware' => 'B', 'role' => 'circuit']];
        yield 'incompatibleCollaborator (deprecated)' => [static fn(): EventDispatcherException => MiddlewareException::incompatibleCollaborator('B', 'tracer', 'startSpan()'), ['middleware' => 'B', 'role' => 'tracer']];
        yield 'circuitOpen' => [static fn(): EventDispatcherException => IntegrationException::circuitOpen('L::h'), ['listener' => 'L::h']];
        yield 'rateLimitExceeded' => [static fn(): EventDispatcherException => IntegrationException::rateLimitExceeded('L::h', 30), ['listener' => 'L::h', 'retryAfter' => 30]];
        yield 'eventSubstituted' => [static fn(): EventDispatcherException => UnexpectedResultException::eventSubstituted('App\\E', 'App\\F'), ['eventClass' => 'App\\E', 'returnedType' => 'App\\F']];
        yield 'spanWithoutEnd' => [static fn(): EventDispatcherException => UnexpectedResultException::spanWithoutEnd('B'), ['bridge' => 'B']];
        yield 'unexpectedResult (deprecated)' => [static fn(): EventDispatcherException => UnexpectedResultException::unexpectedResult('B', 'a span'), ['bridge' => 'B']];
    }

    /**
     * @param \Closure(): EventDispatcherException $factory
     * @param array<string, mixed>                  $data
     */
    #[DataProvider('failureData')]
    #[Test]
    public function eachFailureCarriesItsData(\Closure $factory, array $data): void
    {
        $failure = $factory();
        $carried = [];

        foreach (new \ReflectionObject($failure)->getProperties(\ReflectionProperty::IS_PUBLIC) as $property) {
            $value = $property->getValue($failure);

            if ($property->getDeclaringClass()->getName() === $failure::class && null !== $value && '' !== $value) {
                $carried[$property->getName()] = $value;
            }
        }

        self::assertSame($data, $carried);
    }

    #[Test]
    public function theFactoriesThatTakeATextAreDeprecated(): void
    {
        $replaced = [
            ProviderException::class => ['invalidConfiguration'],
            MiddlewareException::class => ['invalidArgument', 'incompatibleCollaborator'],
            UnexpectedResultException::class => ['unexpectedResult'],
        ];

        foreach ($replaced as $class => $methods) {
            foreach ($methods as $method) {
                self::assertMatchesRegularExpression('/@deprecated 5\.1\.0 Removed in 6\.0\.0/', (string) new \ReflectionMethod($class, $method)->getDocComment(), "{$class}::{$method}");
            }
        }
    }

    #[Test]
    public function resolutionFailedKeepsTheContainerErrorAsPrevious(): void
    {
        $cause = new \LogicException('root cause');
        $e = ListenerResolutionException::resolutionFailed('svc', $cause);

        self::assertSame($cause, $e->getPrevious());
        self::assertStringNotContainsString('root cause', $e->getMessage(), 'the cause is not repeated (E-047)');
    }

    #[Test]
    public function onlyTheIntegrationAndResolutionFailuresAreRuntimeExceptions(): void
    {
        self::assertInstanceOf(\RuntimeException::class, IntegrationException::circuitOpen('L'));
        self::assertInstanceOf(\LogicException::class, ListenerResolutionException::resolutionFailed('svc', new \LogicException()));
        self::assertInstanceOf(\InvalidArgumentException::class, ProviderException::invalidPattern());
        self::assertInstanceOf(\UnexpectedValueException::class, UnexpectedResultException::spanWithoutEnd('B'));
    }

    /**
     * Codes declared in 4.0.x but never thrown must not come back with a
     * different meaning.
     */
    #[Test]
    public function retiredCodesAreNotReused(): void
    {
        $values = array_map(static fn(EdCode $case): int => $case->value, EdCode::cases());

        foreach ([8100, 8101, 8111, 8112, 8113, 8120] as $retired) {
            self::assertNotContains($retired, $values, "retired code {$retired} reused");
        }
    }

    #[Test]
    public function codesSitInTheEdBlockOfTheRegistry(): void
    {
        $block = EdCode::block();

        self::assertSame([8100, 8199], [$block->first, $block->last]);
        self::assertSame('ED', EdCode::prefix());

        foreach (EdCode::cases() as $case) {
            self::assertTrue($block->contains($case->value), $case->name);
        }
    }

    #[Test]
    public function everyExceptionIsFinalAndCarriesTheMarker(): void
    {
        foreach ([InvalidListenerException::class, ProviderException::class, ListenerResolutionException::class, MiddlewareException::class, IntegrationException::class, UnexpectedResultException::class] as $class) {
            self::assertTrue(is_subclass_of($class, EventDispatcherException::class), $class);
            self::assertTrue((new \ReflectionClass($class))->isFinal(), $class);
        }
    }
}
