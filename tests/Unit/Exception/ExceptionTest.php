<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Unit\Exception;

use KaririCode\EventDispatcher\Exception\EventDispatcherException;
use KaririCode\EventDispatcher\Exception\IntegrationException;
use KaririCode\EventDispatcher\Exception\InvalidListenerException;
use KaririCode\EventDispatcher\Exception\MiddlewareException;
use KaririCode\EventDispatcher\Exception\ProviderException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ExceptionTest extends TestCase
{
    /**
     * @return iterable<string, array{EventDispatcherException, int, string}>
     */
    public static function factories(): iterable
    {
        $cause = new \LogicException('root cause');

        yield 'notCallable' => [InvalidListenerException::notCallable(42), 8110, 'type [int]'];
        yield 'invalidMethod' => [InvalidListenerException::invalidMethod('App\\L', 'run'), 8114, 'App\\L::run'];
        yield 'classNotFound' => [InvalidListenerException::classNotFound('App\\Missing'), 8115, 'App\\Missing'];
        yield 'notASubscriber' => [InvalidListenerException::notASubscriber('App\\S'), 8116, 'EventSubscriber'];
        yield 'invalidSubscription' => [InvalidListenerException::invalidSubscription('App\\S', 'App\\E'), 8117, 'App\\E'];
        yield 'resolutionFailed' => [ProviderException::resolutionFailed('svc', $cause), 8121, 'root cause'];
        yield 'invalidPattern' => [ProviderException::invalidPattern('App\\*\\X'), 8122, 'App\\*\\X'];
        yield 'registrationNotSupported' => [ProviderException::registrationNotSupported('App\\P'), 8123, 'App\\P'];
        yield 'invalidConfiguration' => [ProviderException::invalidConfiguration('listeners.X.0', 'a service'), 8124, 'listeners.X.0'];
        yield 'invalidArgument' => [MiddlewareException::invalidArgument('M', 'maxAttempts', 0, '>= 1'), 8130, 'maxAttempts'];
        yield 'circuitOpen' => [IntegrationException::circuitOpen('L::h'), 8150, 'L::h'];
        yield 'rateLimitExceeded' => [IntegrationException::rateLimitExceeded('L::h', 30), 8151, '30s'];
        yield 'eventSubstituted' => [IntegrationException::eventSubstituted('App\\E', 'App\\F'), 8152, 'App\\F'];
        yield 'incompatibleCollaborator' => [IntegrationException::incompatibleCollaborator('B', 'tracer', 'startSpan()'), 8153, 'startSpan()'];
        yield 'unexpectedResult' => [IntegrationException::unexpectedResult('B', 'a span'), 8154, 'a span'];
    }

    #[DataProvider('factories')]
    public function testFactoryProducesCodeAndMessage(EventDispatcherException $e, int $code, string $fragment): void
    {
        self::assertSame($code, $e->getCode());
        self::assertStringContainsString($fragment, $e->getMessage());
        self::assertInstanceOf(\RuntimeException::class, $e);
    }

    public function testResolutionFailedKeepsPrevious(): void
    {
        $cause = new \LogicException('root cause');

        self::assertSame($cause, ProviderException::resolutionFailed('svc', $cause)->getPrevious());
    }

    public function testCodesAreUniqueAndInsideThePackageRange(): void
    {
        $codes = [];
        foreach ([InvalidListenerException::class, ProviderException::class, MiddlewareException::class, IntegrationException::class] as $class) {
            foreach ((new \ReflectionClass($class))->getConstants() as $value) {
                self::assertIsInt($value);
                $codes[] = $value;
            }
        }

        self::assertSame(count($codes), count(array_unique($codes)), 'duplicate error code');
        foreach ($codes as $code) {
            self::assertGreaterThanOrEqual(8100, $code);
            self::assertLessThanOrEqual(8199, $code);
        }
    }

    /**
     * Codes declared in 4.0.x but never thrown must not come back with a
     * different meaning.
     */
    public function testRetiredCodesAreNotReused(): void
    {
        $retired = [8100, 8101, 8111, 8112, 8113, 8120];
        foreach ([InvalidListenerException::class, ProviderException::class, MiddlewareException::class, IntegrationException::class] as $class) {
            foreach ((new \ReflectionClass($class))->getConstants() as $name => $value) {
                self::assertNotContains($value, $retired, "{$class}::{$name} reuses a retired code");
            }
        }
    }

    public function testInheritanceChain(): void
    {
        foreach ([InvalidListenerException::class, ProviderException::class, MiddlewareException::class, IntegrationException::class] as $class) {
            self::assertTrue(is_subclass_of($class, EventDispatcherException::class));
            self::assertTrue((new \ReflectionClass($class))->isFinal());
        }
    }

    /**
     * Multi-part messages are asserted in full so no part can silently go missing.
     */
    public function testMultiPartMessagesAreComplete(): void
    {
        self::assertSame(
            "Subscriber [App\\S] declares an invalid binding for [App\\E]: expected 'method', ['method', int] or [['method', int], ...]",
            InvalidListenerException::invalidSubscription('App\\S', 'App\\E')->getMessage(),
        );
        self::assertSame(
            'Provider [App\\P] does not support listener registration; register listeners on the provider directly or use a Contract\\ListenerProvider',
            ProviderException::registrationNotSupported('App\\P')->getMessage(),
        );
        self::assertSame(
            'Pipeline returned [App\\F] for event [App\\E]; PSR-14 requires every listener to receive the dispatched instance — mutate it in place instead',
            IntegrationException::eventSubstituted('App\\E', 'App\\F')->getMessage(),
        );
    }
}
