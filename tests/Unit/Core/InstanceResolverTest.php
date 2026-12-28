<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Unit\Core;

use KaririCode\EventDispatcher\Core\InstanceResolver;
use KaririCode\EventDispatcher\Exception\EdCode;
use KaririCode\EventDispatcher\Exception\InvalidListenerException;
use KaririCode\EventDispatcher\Exception\ListenerResolutionException;
use KaririCode\EventDispatcher\Exception\ProviderException;
use KaririCode\EventDispatcher\Tests\Fixture\SendWelcomeEmail;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

final class InstanceResolverTest extends TestCase
{
    #[Test]
    public function prefersContainerWhenItHasTheClass(): void
    {
        $instance = new SendWelcomeEmail();
        $container = $this->createMock(ContainerInterface::class);
        $container->method('has')->willReturn(true);
        $container->method('get')->willReturn($instance);

        self::assertSame($instance, (new InstanceResolver($container))->resolve(SendWelcomeEmail::class));
    }

    #[Test]
    public function fallsBackToConstructorWhenContainerLacksTheClass(): void
    {
        $container = $this->createMock(ContainerInterface::class);
        $container->method('has')->willReturn(false);
        $container->expects(self::never())->method('get');

        self::assertInstanceOf(SendWelcomeEmail::class, (new InstanceResolver($container))->resolve(SendWelcomeEmail::class));
    }

    #[Group('fail-closed')]
    #[Test]
    public function unknownClassFailsFast(): void
    {
        $this->expectException(InvalidListenerException::class);
        $this->expectExceptionCode(EdCode::ListenerClassNotFound->value);

        (new InstanceResolver())->resolve('App\\Does\\Not\\Exist');
    }

    #[Group('fail-closed')]
    #[Test]
    public function containerFailureIsWrapped(): void
    {
        $container = $this->createMock(ContainerInterface::class);
        $container->method('has')->willReturn(true);
        $container->method('get')->willThrowException(new \RuntimeException('boom'));

        $this->expectException(ListenerResolutionException::class);
        $this->expectExceptionCode(EdCode::ListenerResolutionFailed->value);

        (new InstanceResolver($container))->resolve(SendWelcomeEmail::class);
    }

    #[Group('fail-closed')]
    #[Test]
    public function containerReturningNonObjectIsRejected(): void
    {
        $container = $this->createMock(ContainerInterface::class);
        $container->method('has')->willReturn(true);
        $container->method('get')->willReturn('not an object');

        $this->expectException(InvalidListenerException::class);
        $this->expectExceptionCode(EdCode::ListenerNotCallable->value);

        (new InstanceResolver($container))->resolve(SendWelcomeEmail::class);
    }
}
