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
    }

    /**
     * The factory runs inside the test, so its code is covered by it.
     *
     * @param \Closure(): EventDispatcherException $factory
     * @param class-string                          $family
     */
    #[DataProvider('factories')]
    public function testFactoryProducesCodeFamilyAndMessage(\Closure $factory, EdCode $code, string $family, string $message): void
    {
        $e = $factory();

        self::assertSame($code, $e->errorCode);
        self::assertSame($code->value, $e->getCode());
        self::assertInstanceOf($family, $e);
        self::assertSame(sprintf('[ED_%d] %s', $code->value, $message), $e->getMessage());
    }

    public function testResolutionFailedKeepsTheContainerErrorAsPrevious(): void
    {
        $cause = new \LogicException('root cause');
        $e = ListenerResolutionException::resolutionFailed('svc', $cause);

        self::assertSame($cause, $e->getPrevious());
        self::assertStringNotContainsString('root cause', $e->getMessage(), 'the cause is not repeated (E-047)');
    }

    public function testOnlyTheIntegrationAndResolutionFailuresAreRuntimeExceptions(): void
    {
        self::assertInstanceOf(\RuntimeException::class, IntegrationException::circuitOpen('L'));
        self::assertInstanceOf(\LogicException::class, ListenerResolutionException::resolutionFailed('svc', new \LogicException()));
        self::assertInstanceOf(\InvalidArgumentException::class, ProviderException::invalidPattern());
        self::assertInstanceOf(\UnexpectedValueException::class, UnexpectedResultException::unexpectedResult('B', 'x'));
    }

    /**
     * Codes declared in 4.0.x but never thrown must not come back with a
     * different meaning.
     */
    public function testRetiredCodesAreNotReused(): void
    {
        $values = array_map(static fn(EdCode $case): int => $case->value, EdCode::cases());

        foreach ([8100, 8101, 8111, 8112, 8113, 8120] as $retired) {
            self::assertNotContains($retired, $values, "retired code {$retired} reused");
        }
    }

    public function testCodesSitInTheEdBlockOfTheRegistry(): void
    {
        $block = EdCode::block();

        self::assertSame([8100, 8199], [$block->first, $block->last]);
        self::assertSame('ED', EdCode::prefix());

        foreach (EdCode::cases() as $case) {
            self::assertTrue($block->contains($case->value), $case->name);
        }
    }

    public function testEveryExceptionIsFinalAndCarriesTheMarker(): void
    {
        foreach ([InvalidListenerException::class, ProviderException::class, ListenerResolutionException::class, MiddlewareException::class, IntegrationException::class, UnexpectedResultException::class] as $class) {
            self::assertTrue(is_subclass_of($class, EventDispatcherException::class), $class);
            self::assertTrue((new \ReflectionClass($class))->isFinal(), $class);
        }
    }
}
