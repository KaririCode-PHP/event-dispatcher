<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Fixtures;

use KaririCode\Contract\Processor\Processor;

/**
 * A kariricode/contract processor that delegates to the closure the test
 * gives.
 */
final readonly class CallbackProcessor implements Processor
{
    /** @param \Closure(mixed): mixed $callback */
    public function __construct(
        private \Closure $callback,
    ) {}

    #[\Override]
    public function process(mixed $input): mixed
    {
        return ($this->callback)($input);
    }
}
