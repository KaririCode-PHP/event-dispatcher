<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Exception;

/**
 * Base exception for every error raised by this package.
 *
 * Catch this type to handle any EventDispatcher failure. Listener
 * exceptions are never wrapped: per PSR-14 the dispatcher rethrows the
 * original throwable, so application errors keep their own types.
 *
 * Error code ranges:
 *   8100-8109  Dispatcher errors (reserved; 8100-8101 retired in 4.1.0)
 *   8110-8119  Listener definition errors   (InvalidListenerException)
 *   8120-8129  Listener provider errors     (ProviderException)
 *   8130-8139  Middleware errors            (MiddlewareException)
 *   8140-8149  Deferred/async errors        (reserved)
 *   8150-8159  Ecosystem integration errors (IntegrationException)
 *
 * Ecosystem allocation (non-overlapping):
 *   1000-1499  AsyncPrimitives
 *   2000-2499  EventLoop
 *   3000-3049  Async
 *   4000-4099  Queue
 *   7100-7199  CircuitBreaker
 *   8100-8199  EventDispatcher (this package)
 *   8200-8249  Observability
 *   8300-8399  RateLimiter
 *
 * ARFA 1.3 P5 (Continuous Observability): stable numeric codes.
 * Spec V4.0: semantic factory methods on each subclass.
 *
 * @see https://www.php-fig.org/psr/psr-14/#error-handling
 *
 * @package KaririCode\EventDispatcher\Exception
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @license MIT
 * @since   4.0.0
 */
class EventDispatcherException extends \RuntimeException
{
}
