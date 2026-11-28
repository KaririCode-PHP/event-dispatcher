<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Contract;

/**
 * Listener that declares its own stable identity.
 *
 * Per-listener middleware (circuit breaking, rate limiting, timing,
 * tracing) keys its state by listener name. Wrappers such as
 * LazyListener implement this contract so that the wrapped service —
 * not the wrapper — is what gets identified.
 *
 * ARFA 1.3 P5 (Continuous Observability): stable identities keep metrics
 * and traces attributable. Spec V4.0: property hook instead of a getter.
 *
 * @see https://wiki.php.net/rfc/property-hooks
 *
 * @package KaririCode\EventDispatcher\Contract
 * @author  Walmir Silva <walmir.silva@kariricode.org>
 * @license MIT
 * @since   4.1.0
 */
interface NamedListener
{
    public string $listenerName { get; }
}
