<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Exception;

use KaririCode\Contract\Exception\ExceptionInterface;

/**
 * Marker every failure of the dispatcher carries, so one catch clause
 * covers the package while each exception still belongs to exactly one
 * kariricode/contract family.
 *
 * Preconditions: implemented only by the final exceptions of this
 * namespace, each extending the kariricode/exception base of its family
 * and carrying an EdCode case in `$errorCode`.
 *
 * Thread-safety: an exception belongs to the call that threw it.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\EventDispatcher\Exception\EdCode;
 * use KaririCode\EventDispatcher\Exception\EventDispatcherException;
 * use KaririCode\EventDispatcher\Provider\WildcardProvider;
 *
 * try {
 *     (new WildcardProvider())->listen('Shop\\*\\Created', 'spl_object_id');
 * } catch (EventDispatcherException $refused) {
 *     assert($refused->getCode() === EdCode::InvalidPattern->value);
 * }
 * assert(isset($refused));
 * ```
 *
 * References: ADR-010; Specification 4.8.1 §8.4; kariricode/contract
 * `Exception\ExceptionInterface`. ARFA 1.3 P5: every failure is coded and
 * catchable as one.
 *
 * @see https://github.com/KaririCode-PHP/exception
 *
 * @api
 */
interface EventDispatcherException extends ExceptionInterface {}
