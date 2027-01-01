<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Fixture;

/** The cases of SpanStatus of kariricode/observability, which is optional and not installed here. */
enum SpanStatus
{
    case Unset;
    case Ok;
    case Error;
}
