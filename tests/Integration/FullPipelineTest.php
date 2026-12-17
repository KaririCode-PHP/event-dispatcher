<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Integration;

use KaririCode\EventDispatcher\Core\EventDispatcher;
use KaririCode\EventDispatcher\Core\ListenerProvider;
use KaririCode\EventDispatcher\Core\SubscriberBinder;
use KaririCode\EventDispatcher\Core\Deferred\DeferredDispatcher;
use KaririCode\EventDispatcher\Core\Middleware\RetryMiddleware;
use KaririCode\EventDispatcher\Core\Middleware\TimingMiddleware;
use KaririCode\EventDispatcher\Provider\AggregateProvider;
use KaririCode\EventDispatcher\Provider\CachedProvider;
use KaririCode\EventDispatcher\Provider\WildcardProvider;
use KaririCode\EventDispatcher\Tests\Fixture\GenericEvent;
use KaririCode\EventDispatcher\Tests\Fixture\OrderPlaced;
use KaririCode\EventDispatcher\Tests\Fixture\OrderSubscriber;
use KaririCode\EventDispatcher\Tests\Fixture\StoppableGenericEvent;
use KaririCode\EventDispatcher\Tests\Fixture\UserCreated;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class FullPipelineTest extends TestCase
{
    /**
     * Scenario: exact-match + wildcard providers composed via aggregate,
     * with timing + retry middleware, subscriber pattern, and observability.
     */
    #[Test]
    public function completeDispatchPipeline(): void
    {
        // ── Setup Providers ──────────────────────────────────────────────────
        $exact = new ListenerProvider();
        $wildcard = new WildcardProvider();
        $aggregate = new AggregateProvider($exact, $wildcard);
        $cached = new CachedProvider($aggregate);

        $dispatcher = new EventDispatcher($cached);

        // ── Middleware ───────────────────────────────────────────────────────
        $timing = new TimingMiddleware();
        $retry = new RetryMiddleware(maxAttempts: 2, baseDelayMs: 0);
        $dispatcher->addMiddleware($timing);
        $dispatcher->addMiddleware($retry);

        // ── Listeners ────────────────────────────────────────────────────────
        $log = [];

        $exact->listen(UserCreated::class, static function (UserCreated $e) use (&$log): void {
            $log[] = "user.created:{$e->userId}";
        }, 100);

        $wildcard->listen(
            'KaririCode\\EventDispatcher\\Tests\\Fixture\\User*',
            static function (object $e) use (&$log): void {
                $log[] = 'wildcard:user.*';
            },
        );

        // ── Subscriber ───────────────────────────────────────────────────────
        // The dispatcher composes a read-only CachedProvider, so bindings
        // go to the registrable provider underneath it.
        $subscriber = new OrderSubscriber();
        (new SubscriberBinder())->bind($subscriber, $exact);

        // ── Dispatch ─────────────────────────────────────────────────────────
        $dispatcher->dispatch(new UserCreated(42, 'test@example.com'));
        $dispatcher->dispatch(new OrderPlaced('ORD-1', 199.99));

        // ── Assertions ───────────────────────────────────────────────────────
        self::assertContains('user.created:42', $log);
        self::assertContains('wildcard:user.*', $log);
        self::assertTrue($subscriber->placedHandled);
        self::assertTrue($subscriber->createdHandled);

        // Timing middleware recorded invocations
        self::assertGreaterThan(0, count($timing->measurements));
    }

    /**
     * Scenario: deferred dispatch buffers events, then flushes after
     * simulated "transaction commit".
     */
    #[Test]
    public function deferredDispatchAfterTransaction(): void
    {
        $provider = new ListenerProvider();
        $inner = new EventDispatcher($provider);
        $deferred = new DeferredDispatcher($inner);

        $processed = [];
        $provider->listen(UserCreated::class, static function (UserCreated $e) use (&$processed): void {
            $processed[] = $e->userId;
        });

        // Simulate business logic with deferred events
        $deferred->defer(new UserCreated(1, 'a@b.com'));
        $deferred->defer(new UserCreated(2, 'c@d.com'));

        // Nothing processed yet
        self::assertEmpty($processed);
        self::assertSame(2, $deferred->pendingCount());

        // Simulate "commit" → flush
        $deferred->flush();

        self::assertSame([1, 2], $processed);
        self::assertSame(0, $deferred->pendingCount());
    }

    /**
     * Scenario: deferred dispatch with rollback (discard).
     */
    #[Test]
    public function deferredDispatchWithRollback(): void
    {
        $provider = new ListenerProvider();
        $inner = new EventDispatcher($provider);
        $deferred = new DeferredDispatcher($inner);

        $called = false;
        $provider->listen(GenericEvent::class, static function () use (&$called): void {
            $called = true;
        });

        $deferred->defer(new GenericEvent());
        $deferred->discard(); // Rollback

        self::assertFalse($called);
        self::assertSame(0, $deferred->pendingCount());
    }

    /**
     * Scenario: dispatchWithResult captures partial failures.
     */
    #[Test]
    public function dispatchWithResultPartialFailure(): void
    {
        $provider = new ListenerProvider();
        $dispatcher = new EventDispatcher($provider);

        $provider->listen(GenericEvent::class, static function (GenericEvent $e): void {
            $e->handled = true;
        }, 100);

        $provider->listen(GenericEvent::class, static function (): void {
            throw new \RuntimeException('partial fail');
        }, 0);

        $result = $dispatcher->dispatchWithResult(new GenericEvent());

        self::assertSame(2, $result->listenersInvoked);
        self::assertTrue($result->listenerResults[0]->succeeded);
        self::assertFalse($result->listenerResults[1]->succeeded);
        self::assertTrue($result->event->handled);
    }

    /**
     * Scenario: propagation stop with observability.
     */
    #[Test]
    public function propagationStopWithObservability(): void
    {
        $provider = new ListenerProvider();
        $dispatcher = new EventDispatcher($provider);

        $provider->listen(StoppableGenericEvent::class, static function (StoppableGenericEvent $e): void {
            ++$e->handlerCount;
            $e->stop();
        }, 100);

        $provider->listen(StoppableGenericEvent::class, static function (StoppableGenericEvent $e): void {
            ++$e->handlerCount;
        }, 0);

        $result = $dispatcher->dispatchWithResult(new StoppableGenericEvent());

        self::assertTrue($result->propagationStopped);
        self::assertSame(1, $result->listenersInvoked);
        self::assertSame(1, $result->event->handlerCount);
    }

    /**
     * Scenario: cached provider warm-up for daemon mode.
     */
    #[Test]
    public function cachedProviderDaemonMode(): void
    {
        $inner = new ListenerProvider();
        $inner->listen(UserCreated::class, static function (): void {});
        $inner->listen(OrderPlaced::class, static function (): void {});

        $cached = new CachedProvider($inner);

        // Warm up during bootstrap
        $cached->warmUp([
            new UserCreated(0, ''),
            new OrderPlaced('', 0),
        ]);

        // Freeze to prevent memory growth
        $cached->freeze();

        // Verify cached listeners still work
        $listeners = iterator_to_array($cached->getListenersForEvent(new UserCreated(1, 'a@b.com')));
        self::assertCount(1, $listeners);
    }

    /**
     * Scenario: retry middleware recovers from transient failure.
     */
    #[Test]
    public function retryMiddlewareRecovery(): void
    {
        $provider = new ListenerProvider();
        $dispatcher = new EventDispatcher($provider);
        $dispatcher->addMiddleware(new RetryMiddleware(maxAttempts: 3, baseDelayMs: 0));

        $attempts = 0;
        $provider->listen(GenericEvent::class, static function () use (&$attempts): void {
            ++$attempts;
            if ($attempts < 3) {
                throw new \RuntimeException("transient #{$attempts}");
            }
        });

        $dispatcher->dispatch(new GenericEvent());
        self::assertSame(3, $attempts);
    }
}
