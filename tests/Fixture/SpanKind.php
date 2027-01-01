<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Fixture;

/** The first cases of SpanKind of kariricode/observability, which is optional and not installed here. */
enum SpanKind
{
    case Client;
    case Internal;
}
