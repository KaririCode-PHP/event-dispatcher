<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Contract;

/**
 * Class that declares its own event bindings.
 *
 * getSubscribedEvents() maps an event type name to one of three shapes
 * (the same shapes Symfony's EventSubscriberInterface accepts):
 *
 * ```php
 * return [
 *     UserCreated::class  => 'onUserCreated',                    // priority 0
 *     OrderPlaced::class  => ['onOrderPlaced', 100],             // one method + priority
 *     PaymentFailed::class => [['alert', 10], ['audit', -10]],   // several methods
 * ];
 * ```
 *
 * Every referenced method must be public. Malformed entries raise
 * InvalidListenerException at registration time.
 *
 * ARFA 1.3 P4. Spec V4.0: contract without the Interface suffix.
 *
 * @see https://www.php-fig.org/psr/psr-14/#listener-provider
 *
 * @package KaririCode\EventDispatcher\Contract
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @license MIT
 * @since   4.0.0
 */
interface EventSubscriber
{
    /**
     * @return array<string, string|array<int, mixed>>
     */
    public function getSubscribedEvents(): array;
}
