<?php

declare(strict_types=1);

// KaririCode Devkit (kcode) installs the toolchain into .kcode/ and runs it
// with the configs committed at the root (ADR-009). Versions are exact, so
// every run uses the toolchain the gates were last verified with (§32).
// psr/container and psr/log in require-dev are not tools: the tests of
// ContainerProvider, LazyListener and LoggingMiddleware need them.
return [
    // An application dispatches events on the requests it serves: the lane
    // counts the instructions of dispatching to three listeners, and
    // `composer perf-cachegrind` fails when it grows more than 1% (§13.4,
    // E-078; ADR-012).
    'performance' => [
        'benchmarks' => [
            'event-dispatcher-dispatch' => ['script' => 'tools/quality/lane-dispatch.php'],
        ],
        'modes' => ['opcache', 'jit'],
        'tolerance' => 0.01,
        'instruction_baseline' => 'tools/quality/devkit-instructions.json',
    ],
    'quality_profile' => 'kariricode',
    'root_configs' => true,
    'tools' => [
        'phpunit' => '11.5.56',
        'phpstan' => '2.3.7',
        'phpstan/phpstan-strict-rules' => '2.1.2',
        'psalm' => '6.19.1',
        'php-cs-fixer' => '3.95.27',
        'infection/infection' => '0.35.5',
        'tomasvotruba/cognitive-complexity' => '1.2.0',
    ],
];
