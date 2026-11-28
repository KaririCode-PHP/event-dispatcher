<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Unit\Core;

use KaririCode\EventDispatcher\Exception\ListenerResolutionException;
use KaririCode\EventDispatcher\Exception\EdCode;
use KaririCode\EventDispatcher\Core\InstanceResolver;
use KaririCode\EventDispatcher\Exception\InvalidListenerException;
use KaririCode\EventDispatcher\Exception\ProviderException;
use KaririCode\EventDispatcher\Tests\Fixtures\SendWelcomeEmail;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

final class InstanceResolverTest extends TestCase
{
    public function testPrefersContainerWhenItHasTheClass(): void
    {
        $instance = new SendWelcomeEmail();
        $container = $this->createMock(ContainerInterface::class);
        $container->method('has')->willReturn(true);
        $container->method('get')->willReturn($instance);

        self::assertSame($instance, (new InstanceResolver($container))->resolve(SendWelcomeEmail::class));
    }

    public function testFallsBackToConstructorWhenContainerLacksTheClass(): void
    {
        $container = $this->createMock(ContainerInterface::class);
        $container->method('has')->willReturn(false);
        $container->expects(self::never())->method('get');

        self::assertInstanceOf(SendWelcomeEmail::class, (new InstanceResolver($container))->resolve(SendWelcomeEmail::class));
    }

    public function testUnknownClassFailsFast(): void
    {
        $this->expectException(InvalidListenerException::class);
        $this->expectExceptionCode(EdCode::ListenerClassNotFound->value);

        (new InstanceResolver())->resolve('App\\Does\\Not\\Exist');
    }

    public function testContainerFailureIsWrapped(): void
    {
        $container = $this->createMock(ContainerInterface::class);
        $container->method('has')->willReturn(true);
        $container->method('get')->willThrowException(new \RuntimeException('boom'));

        $this->expectException(ListenerResolutionException::class);
        $this->expectExceptionCode(EdCode::ListenerResolutionFailed->value);

        (new InstanceResolver($container))->resolve(SendWelcomeEmail::class);
    }

    public function testContainerReturningNonObjectIsRejected(): void
    {
        $container = $this->createMock(ContainerInterface::class);
        $container->method('has')->willReturn(true);
        $container->method('get')->willReturn('not an object');

        $this->expectException(InvalidListenerException::class);
        $this->expectExceptionCode(EdCode::ListenerNotCallable->value);

        (new InstanceResolver($container))->resolve(SendWelcomeEmail::class);
    }
}
