<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Unit\Core;

use KaririCode\EventDispatcher\Core\LazyListener;
use KaririCode\EventDispatcher\Core\ListenerNameResolver;
use KaririCode\EventDispatcher\Tests\Fixture\SendWelcomeEmail;
use KaririCode\EventDispatcher\Tests\Fixture\UserLifecycleHandler;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

final class ListenerNameResolverTest extends TestCase
{
    private ListenerNameResolver $resolver;

    protected function setUp(): void
    {
        $this->resolver = new ListenerNameResolver();
    }

    #[Test]
    public function arrayCallableWithInstance(): void
    {
        self::assertSame(
            UserLifecycleHandler::class . '::onCreated',
            $this->resolver->resolve([new UserLifecycleHandler(), 'onCreated']),
        );
    }

    #[Test]
    public function stringCallables(): void
    {
        self::assertSame('strlen', $this->resolver->resolve('strlen'));
        self::assertSame('DateTime::createFromFormat', $this->resolver->resolve('DateTime::createFromFormat'));
    }

    #[Test]
    public function invokableObject(): void
    {
        self::assertSame(SendWelcomeEmail::class . '::__invoke', $this->resolver->resolve(new SendWelcomeEmail()));
    }

    #[Test]
    public function firstClassCallableResolvesToMethod(): void
    {
        $handler = new UserLifecycleHandler();

        self::assertSame(UserLifecycleHandler::class . '::onDeleted', $this->resolver->resolve($handler->onDeleted(...)));
        self::assertSame('strlen', $this->resolver->resolve(strlen(...)));
    }

    #[Test]
    public function anonymousClosuresAreNamedByDefinitionSite(): void
    {
        $first = static function (): void {};
        $second = static function (): void {};

        $a = $this->resolver->resolve($first);
        $b = $this->resolver->resolve($second);

        self::assertNotSame($a, $b);
        self::assertStringStartsWith('{closure:', $a);
        self::assertSame($a, $this->resolver->resolve($first), 'names are stable');
    }

    #[Test]
    public function namedListenerDeclaresItsOwnIdentity(): void
    {
        $listener = new LazyListener($this->createStub(ContainerInterface::class), 'mailer.welcome', 'send');

        self::assertSame('mailer.welcome::send', $this->resolver->resolve($listener));
    }
}
