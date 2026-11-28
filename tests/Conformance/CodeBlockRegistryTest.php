<?php

declare(strict_types=1);

namespace KaririCode\EventDispatcher\Tests\Conformance;

use KaririCode\EventDispatcher\Exception\EdCode;
use KaririCode\Exception\ErrorCodeTable;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * EdCode against the ecosystem registry of record, CODE-BLOCKS.md of
 * kariricode/exception, read from the installed package (ADR-010).
 */
#[CoversNothing]
final class CodeBlockRegistryTest extends TestCase
{
    private const string REGISTRY = __DIR__ . '/../../vendor/kariricode/exception/CODE-BLOCKS.md';

    #[Test]
    public function edCodeIsAValidCodeTable(): void
    {
        $table = new ErrorCodeTable(EdCode::class);

        self::assertSame('ED', $table->prefix);
        self::assertSame([8100, 8199], [$table->block->first, $table->block->last]);
    }

    #[Test]
    public function theRegistryGivesThisPackageItsBlockAndPrefix(): void
    {
        $rows = array_values(array_filter(
            file(self::REGISTRY, FILE_IGNORE_NEW_LINES) ?: [],
            static fn(string $line): bool => str_contains($line, '| kariricode/event-dispatcher |'),
        ));

        self::assertCount(1, $rows, 'one block for kariricode/event-dispatcher');
        self::assertMatchesRegularExpression('/\A\| 8100–8199 \| ED \| kariricode\/event-dispatcher \| (released|claimed) \|/u', $rows[0]);
    }

    #[Test]
    public function codesFollowTheDocumentedLayout(): void
    {
        $ranges = [
            'listeners and subscribers' => [8110, 8119],
            'providers and the container' => [8120, 8129],
            'middleware' => [8130, 8139],
            'bridges' => [8150, 8159],
        ];

        foreach (EdCode::cases() as $case) {
            $inRange = array_filter($ranges, static fn(array $range): bool => $case->value >= $range[0] && $case->value <= $range[1]);
            self::assertCount(1, $inRange, $case->name . ' sits in a documented range');
        }
    }
}
