<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Exception;

use KaririCode\Exception\ContainerException;

/**
 * The PSR-11 container failed to build a listener service the
 * configuration names, so the listener cannot run.
 *
 * Preconditions: the container's own throwable is kept as the previous
 * exception; its message is not repeated (errata E-047).
 *
 * Thread-safety: an exception belongs to the call that threw it.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     try {
 *         $dispatcher->dispatch(new OrderPlaced($id));
 *     } catch (ListenerResolutionException $e) {
 *         $cause = $e->getPrevious();
 *     }
 *
 * References: ADR-010, ADR-012; Specification 4.8.1 §8.4, errata E-047; family
 * ContainerFailure of kariricode/contract; PSR-11. ARFA 1.3 P5: coded
 * failures.
 *
 * @see https://www.php-fig.org/psr/psr-11/
 *
 * @api
 */
final class ListenerResolutionException extends ContainerException implements EventDispatcherException
{
    /** The listener service the container failed to build. */
    public private(set) string $serviceId = '';

    private function __construct(EdCode $code, string $message, \Throwable $previous)
    {
        parent::__construct(errorCode: $code, message: $message, previous: $previous);
    }

    public static function resolutionFailed(string $serviceId, \Throwable $previous): self
    {
        $failed = new self(
            code: EdCode::ListenerResolutionFailed,
            message: "The container failed to build listener service '{$serviceId}'",
            previous: $previous,
        );
        $failed->serviceId = $serviceId;

        return $failed;
    }
}
