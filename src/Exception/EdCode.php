<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Exception;

use KaririCode\Exception\CodeBlock;
use KaririCode\Exception\ErrorCode;

/**
 * The error codes of kariricode/event-dispatcher: block 8100–8199 of the
 * ecosystem registry under the prefix ED, so a log line that starts with
 * `[ED_8122]` names this package and one failure.
 *
 * Error code ranges:
 *   8110-8119  Listeners and subscribers (InvalidListenerException)
 *   8120-8129  Providers and the container (ProviderException,
 *              ListenerResolutionException)
 *   8130-8139  Middleware configuration (MiddlewareException)
 *   8150-8159  Bridges to the ecosystem (IntegrationException,
 *              UnexpectedResultException; 8153 in MiddlewareException)
 *   8100-8109, 8140-8149, 8160-8199  reserved; 8100, 8101, 8111–8113 and
 *   8120 were retired in 4.1.0 and are never reused
 *
 * Preconditions: a code is stable API (registry rule 4): a case is never
 * renumbered and a retired value is never reused.
 *
 * Thread-safety: an enum; immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\EventDispatcher\Exception\EdCode;
 *
 * $code = EdCode::from(8122);
 *
 * assert($code === EdCode::InvalidPattern);
 * assert(EdCode::prefix() . '_' . $code->value === 'ED_8122');
 * ```
 *
 * References: ADR-010; Specification 4.8.1 §8.4; the registry of record,
 * CODE-BLOCKS.md of kariricode/exception. ARFA 1.3 P5: stable,
 * machine-readable codes.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
enum EdCode: int implements ErrorCode
{
    case ListenerNotCallable = 8110;
    case InvalidListenerMethod = 8114;
    case ListenerClassNotFound = 8115;
    case NotASubscriber = 8116;
    case InvalidSubscription = 8117;
    case ListenerResolutionFailed = 8121;
    case InvalidPattern = 8122;
    case RegistrationNotSupported = 8123;
    case InvalidConfiguration = 8124;
    case InvalidMiddlewareArgument = 8130;
    case CircuitOpen = 8150;
    case RateLimitExceeded = 8151;
    case EventSubstituted = 8152;
    case IncompatibleCollaborator = 8153;
    case UnexpectedResult = 8154;

    #[\Override]
    public static function prefix(): string
    {
        return 'ED';
    }

    #[\Override]
    public static function block(): CodeBlock
    {
        return new CodeBlock(8100, 8199);
    }
}
