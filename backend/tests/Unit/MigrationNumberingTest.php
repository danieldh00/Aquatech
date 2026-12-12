<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Migrations are numbered positionally (0001_, 0002_, ...) and database/laatste-migratie.txt
 * holds the highest number. Each domain has its own block of numbers (docs/omzetting/migratienummers.md),
 * so gaps are allowed; a duplicate number fails here instead of in production.
 */
final class MigrationNumberingTest extends TestCase
{
    public function test_migration_numbers_are_unique_and_match_the_marker_file(): void
    {
        $dir = dirname(__DIR__, 2).'/database';
        $files = array_map('basename', glob($dir.'/migrations/*.php') ?: []);
        sort($files);

        $numbers = [];
        foreach ($files as $file) {
            $this->assertMatchesRegularExpression('/^\d{4}_[a-z0-9_]+\.php$/', $file);
            $numbers[] = (int) substr($file, 0, 4);
        }

        if ($numbers === []) {
            $this->fail('No migrations found.');
        }
        $this->assertSame(array_values(array_unique($numbers)), $numbers, 'Every migration needs its own number.');
        $this->assertSame(
            sprintf('%04d', max($numbers)),
            trim((string) file_get_contents($dir.'/laatste-migratie.txt')),
        );
    }
}
