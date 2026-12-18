<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Convention guards (Melding: TAK-0193): controllers read input through a FormRequest, a raw `DB::table()` file names
 * the tenant, and nobody passes `$request->all()` on. Existing exceptions are in tests/Fixtures/conventions-baseline.json;
 * that list only gets shorter: a new file must comply, and a fixed file must be removed from the list.
 */
final class ConventionsTest extends TestCase
{
    public function test_controllers_validate_through_a_form_request(): void
    {
        $this->assertMatchesBaseline('inline_validate', static fn (string $path, string $code): bool => str_ends_with($path, 'Controller.php') && preg_match('/->validate\(|Validator::make/', $code) === 1);
    }

    public function test_raw_table_queries_name_the_tenant(): void
    {
        $this->assertMatchesBaseline('raw_db_without_tenant', static fn (string $path, string $code): bool => str_contains($code, 'DB::table(') && preg_match('/tenant_id|Tenancy|tenancy/', $code) !== 1);
    }

    public function test_the_whole_request_is_never_passed_on(): void
    {
        $this->assertMatchesBaseline('request_all', static fn (string $path, string $code): bool => preg_match('/\$request->all\(\)|request\(\)->all\(\)/', $code) === 1);
    }

    /**
     * @param  callable(string, string): bool  $violates
     */
    private function assertMatchesBaseline(string $rule, callable $violates): void
    {
        $baseline = json_decode((string) file_get_contents(__DIR__.'/../Fixtures/conventions-baseline.json'), true);
        $this->assertIsArray($baseline);
        $allowed = is_array($baseline[$rule] ?? null) ? array_values(array_filter($baseline[$rule], is_string(...))) : [];
        $found = [];
        $root = dirname(__DIR__, 2);
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/app', RecursiveDirectoryIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (! $file instanceof SplFileInfo || $file->getExtension() !== 'php') {
                continue;
            }
            $path = 'app'.substr($file->getPathname(), strlen($root.'/app'));
            if ($violates($path, (string) file_get_contents($file->getPathname()))) {
                $found[] = $path;
            }
        }
        sort($found);
        $this->assertSame([], array_values(array_diff($found, $allowed)), 'New violation of the rule "'.$rule.'": fix it instead of adding it to the baseline.');
        $this->assertSame([], array_values(array_diff($allowed, $found)), 'Fixed: remove these files from "'.$rule.'" in tests/Fixtures/conventions-baseline.json.');
    }
}
