<?php

declare(strict_types=1);

/*
 * Shared fixture of the README's PHP examples. kcode docs:examples:run runs
 * every example in a fresh process after this file, so the examples that go
 * on from the quickstart find what it built.
 */

use KaririCode\EventDispatcher\Core\EventDispatcher;
use KaririCode\EventDispatcher\Core\ListenerProvider;

$provider = new ListenerProvider();
$dispatcher = new EventDispatcher($provider);
