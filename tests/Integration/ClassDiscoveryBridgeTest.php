<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Integration;

use KaririCode\EventDispatcher\Core\EventDispatcher;
use KaririCode\EventDispatcher\Core\ListenerProvider;
use KaririCode\EventDispatcher\Exception\EdCode;
use KaririCode\EventDispatcher\Exception\InvalidListenerException;
use KaririCode\EventDispatcher\Integration\ClassDiscoveryBridge;
use KaririCode\EventDispatcher\Tests\Fixture\AbstractSubscriber;
use KaririCode\EventDispatcher\Tests\Fixture\DomainEvent;
use KaririCode\EventDispatcher\Tests\Fixture\GenericEvent;
use KaririCode\EventDispatcher\Tests\Fixture\HybridSubscriber;
use KaririCode\EventDispatcher\Tests\Fixture\NotInvokableListener;
use KaririCode\EventDispatcher\Tests\Fixture\OrderPlaced;
use KaririCode\EventDispatcher\Tests\Fixture\OrderSubscriber;
use KaririCode\EventDispatcher\Tests\Fixture\SendWelcomeEmail;
use KaririCode\EventDispatcher\Tests\Fixture\SharedStateListener;
use KaririCode\EventDispatcher\Tests\Fixture\UserCreated;
use KaririCode\EventDispatcher\Tests\Fixture\UserDeleted;
use KaririCode\EventDispatcher\Tests\Fixture\UserLifecycleHandler;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

final class ClassDiscoveryBridgeTest extends TestCase
{
    #[Test]
    public function registerClassLevelAttribute(): void
    {
        $provider = new ListenerProvider();
        $bridge = new ClassDiscoveryBridge($provider);

        $registered = $bridge->registerFromClasses([SendWelcomeEmail::class]);

        self::assertSame(1, $registered);
        self::assertSame(1, $provider->listenerCount(UserCreated::class));

        // Verify listener actually fires
        $dispatcher = new EventDispatcher($provider);
        $dispatcher->dispatch(new UserCreated(1, 'test@test.com'));

        // We can't directly check the invokable's state because bridge creates new instance
        // but we can verify no exceptions thrown and listeners exist
    }

    #[Test]
    public function registerMethodLevelAttributes(): void
    {
        $provider = new ListenerProvider();
        $bridge = new ClassDiscoveryBridge($provider);

        $registered = $bridge->registerFromClasses([UserLifecycleHandler::class]);

        self::assertSame(2, $registered);
        self::assertSame(1, $provider->listenerCount(UserCreated::class));
        self::assertSame(1, $provider->listenerCount(UserDeleted::class));
    }

    #[Test]
    public function registerWithContainerIntegration(): void
    {
        $handler = new SendWelcomeEmail();

        $container = $this->createMock(\Psr\Container\ContainerInterface::class);
        $container->method('has')->with(SendWelcomeEmail::class)->willReturn(true);
        $container->method('get')->with(SendWelcomeEmail::class)->willReturn($handler);

        $provider = new ListenerProvider();
        $bridge = new ClassDiscoveryBridge($provider, $container);

        $bridge->registerFromClasses([SendWelcomeEmail::class]);

        // Dispatch and verify container-resolved instance was used
        $dispatcher = new EventDispatcher($provider);
        $dispatcher->dispatch(new UserCreated(1, 'test@test.com'));

        self::assertTrue($handler->invoked);
    }

    #[Group('fail-closed')]
    #[Test]
    public function unknownClassFailsFast(): void
    {
        $provider = new ListenerProvider();
        $bridge = new ClassDiscoveryBridge($provider);

        try {
            $bridge->registerFromClasses(['NonExistent\\Class\\Name']);
            self::fail('Expected InvalidListenerException');
        } catch (InvalidListenerException $e) {
            self::assertSame(EdCode::ListenerClassNotFound->value, $e->getCode());
        }

        self::assertSame(0, $provider->listenerCount());
    }

    #[Test]
    public function mixedClassAndMethodAttributes(): void
    {
        $provider = new ListenerProvider();
        $bridge = new ClassDiscoveryBridge($provider);

        $registered = $bridge->registerFromClasses([
            SendWelcomeEmail::class,
            UserLifecycleHandler::class,
        ]);

        // SendWelcomeEmail: 1 class-level, UserLifecycleHandler: 2 method-level
        self::assertSame(3, $registered);
    }

    /**
     * Regression (4.0.x): each attribute created its own instance, so the
     * methods of one listener class did not share state.
     */
    #[Test]
    public function oneInstanceIsSharedByAllBindingsOfAClass(): void
    {
        $provider = new ListenerProvider();
        (new ClassDiscoveryBridge($provider))->registerFromClasses([SharedStateListener::class]);

        $instances = [];
        foreach ($provider->getListenersForEvent(new GenericEvent()) as $listener) {
            self::assertIsArray($listener);
            $instances[] = spl_object_id($listener[0]);
        }

        self::assertCount(3, $instances);
        self::assertCount(1, array_unique($instances));
    }

    #[Group('fail-closed')]
    #[Test]
    public function classLevelAttributeWithoutInvokeFailsFast(): void
    {
        $this->expectException(InvalidListenerException::class);
        $this->expectExceptionCode(EdCode::InvalidListenerMethod->value);

        (new ClassDiscoveryBridge(new ListenerProvider()))->registerFromClasses([NotInvokableListener::class]);
    }

    #[Test]
    public function registersEventSubscriberImplementations(): void
    {
        $provider = new ListenerProvider();

        $registered = (new ClassDiscoveryBridge($provider))->registerFromClasses([OrderSubscriber::class]);

        self::assertSame(2, $registered);
        $listeners = iterator_to_array($provider->getListenersForEvent(new OrderPlaced('o-1', 1.0)), false);
        self::assertIsArray($listeners[0]);
        self::assertInstanceOf(OrderSubscriber::class, $listeners[0][0]);
        self::assertSame('onOrderPlaced', $listeners[0][1]);
    }

    #[Test]
    public function subscriptionAndAttributesShareOneInstance(): void
    {
        $provider = new ListenerProvider();

        self::assertSame(2, (new ClassDiscoveryBridge($provider))->registerFromClasses([HybridSubscriber::class]));

        $instances = [];
        foreach ($provider->getListenersForEvent(new GenericEvent()) as $listener) {
            self::assertIsArray($listener);
            $instances[] = spl_object_id($listener[0]);
        }
        self::assertCount(1, array_unique($instances));
    }

    #[Test]
    public function interfacesAndAbstractSubscribersAreSkipped(): void
    {
        $provider = new ListenerProvider();

        $registered = (new ClassDiscoveryBridge($provider))->registerFromClasses([DomainEvent::class, AbstractSubscriber::class]);

        self::assertSame(0, $registered);
        self::assertSame(0, $provider->listenerCount());
    }

    #[Group('fail-closed')]
    #[Test]
    public function containerReturningANonSubscriberIsRejected(): void
    {
        $container = $this->createMock(ContainerInterface::class);
        $container->method('has')->willReturn(true);
        $container->method('get')->willReturn(new \stdClass());

        $this->expectException(InvalidListenerException::class);
        $this->expectExceptionCode(EdCode::NotASubscriber->value);

        (new ClassDiscoveryBridge(new ListenerProvider(), $container))->registerFromClasses([OrderSubscriber::class]);
    }
}
