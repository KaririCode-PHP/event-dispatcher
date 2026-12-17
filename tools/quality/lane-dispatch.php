<?php

declare(strict_types=1);

/*
 * The workload of the lane event-dispatcher-dispatch, for kcode
 * perf:cachegrind (Specification 4.8.1 §13.4, E-078): an application
 * dispatches events on the requests it serves. Devkit passes the number of
 * passes in $argv[1] and counts the instructions of one steady pass. A pass
 * dispatches 1,000 events to three listeners of different priorities
 * through the listener provider; it reads every result (E-094), and a run
 * whose count of handled events differs from the expected one fails
 * (ADR-012).
 */

use KaririCode\EventDispatcher\Core\EventDispatcher;
use KaririCode\EventDispatcher\Core\ListenerProvider;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

// The cycle collector runs when its root buffer fills, at sizes unrelated to the
// dispatcher, and would move a count from one run to the next (§13.4).
gc_disable();

const LANE_EVENTS = 1_000;

/** A plain PSR-14 event: Event would read the clock for its metadata. */
final class LaneEvent
{
    public int $handled = 0;
}

$passes = (int) ($argv[1] ?? 1);
$dispatcher = new EventDispatcher(new ListenerProvider());
$handle = static function (LaneEvent $event): void {
    ++$event->handled;
};

foreach ([100, 0, -100] as $priority) {
    $dispatcher->listen(LaneEvent::class, $handle, priority: $priority);
}

$handled = 0;
for ($pass = 0; $pass < $passes; ++$pass) {
    for ($i = 0; $i < LANE_EVENTS; ++$i) {
        $event = $dispatcher->dispatch(new LaneEvent());
        $handled += $event instanceof LaneEvent ? $event->handled : 0;
    }
}

if ($handled !== $passes * LANE_EVENTS * 3) {
    fwrite(STDERR, sprintf("The lane handled %d of %d events.\n", $handled, $passes * LANE_EVENTS * 3));
    exit(1);
}
