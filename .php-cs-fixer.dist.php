<?php

declare(strict_types=1);

/*
 * Code style gate for kariricode/event-dispatcher.
 *
 * PSR-12 baseline plus the KaririCode Spec V4.0 import rules
 * (alphabetical, no unused imports) and strict types in every file.
 */
$finder = PhpCsFixer\Finder::create()
    ->in([__DIR__ . '/src', __DIR__ . '/tests']);

return (new PhpCsFixer\Config())
    ->setRiskyAllowed(true)
    ->setRules([
        '@PSR12' => true,
        'declare_strict_types' => true,
        'no_unused_imports' => true,
        'ordered_imports' => ['sort_algorithm' => 'alpha', 'imports_order' => ['class', 'function', 'const']],
    ])
    ->setFinder($finder);
