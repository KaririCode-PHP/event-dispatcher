<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Unit\Core;

use KaririCode\EventDispatcher\Core\LazyListener;
use KaririCode\EventDispatcher\Core\ListenerNameResolver;
use KaririCode\EventDispatcher\Tests\Fixtures\SendWelcomeEmail;
use KaririCode\EventDispatcher\Tests\Fixtures\UserLifecycleHandler;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

final class ListenerNameResolverTest extends TestCase
{
    private ListenerNameResolver $resolver;

    protected function setUp(): void
    {
        $this->resolver = new ListenerNameResolver();
    }

    public function testArrayCallableWithInstance(): void
    {
        self::assertSame(
            UserLifecycleHandler::class . '::onCreated',
            $this->resolver->resolve([new UserLifecycleHandler(), 'onCreated']),
        );
    }

    public function testStringCallables(): void
    {
        self::assertSame('strlen', $this->resolver->resolve('strlen'));
        self::assertSame('DateTime::createFromFormat', $this->resolver->resolve('DateTime::createFromFormat'));
    }

    public function testInvokableObject(): void
    {
        self::assertSame(SendWelcomeEmail::class . '::__invoke', $this->resolver->resolve(new SendWelcomeEmail()));
    }

    public function testFirstClassCallableResolvesToMethod(): void
    {
        $handler = new UserLifecycleHandler();

        self::assertSame(UserLifecycleHandler::class . '::onDeleted', $this->resolver->resolve($handler->onDeleted(...)));
        self::assertSame('strlen', $this->resolver->resolve(strlen(...)));
    }

    public function testAnonymousClosuresAreNamedByDefinitionSite(): void
    {
        $first = static function (): void {
        };
        $second = static function (): void {
        };

        $a = $this->resolver->resolve($first);
        $b = $this->resolver->resolve($second);

        self::assertNotSame($a, $b);
        self::assertStringStartsWith('{closure:', $a);
        self::assertSame($a, $this->resolver->resolve($first), 'names are stable');
    }

    public function testNamedListenerDeclaresItsOwnIdentity(): void
    {
        $listener = new LazyListener($this->createStub(ContainerInterface::class), 'mailer.welcome', 'send');

        self::assertSame('mailer.welcome::send', $this->resolver->resolve($listener));
    }
}
