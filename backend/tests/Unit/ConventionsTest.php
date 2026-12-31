<?php

namespace Tests\Unit;

use PhpToken;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Convention guards (Melding: TAK-0193): controllers read input through a FormRequest, every raw `DB::table()` query
 * names the tenant, and nobody passes `$request->all()` on. Existing exceptions are in tests/Fixtures/conventions-baseline.json;
 * that list only gets shorter: a new file must comply, and a fixed file must be removed from the list.
 */
final class ConventionsTest extends TestCase
{
    /** Tables of the framework, without tenant_id. */
    private const string WITHOUT_TENANT = "/^DB::table\\('(sessions|jobs|failed_jobs|migrations)'\\)/";

    public function test_controllers_validate_through_a_form_request(): void
    {
        $this->assertMatchesBaseline('inline_validate', static fn (string $path, string $code): bool => str_ends_with($path, 'Controller.php') && preg_match('/->validate\(|Validator::make/', $code) === 1);
    }

    /**
     * Per query, not per file (Melding: TAK-0396): row level security protects the live app, but the tests run as superuser
     * and do not show a forgotten tenant. The queries in the baseline take ids that were read for the tenant.
     */
    public function test_raw_table_queries_name_the_tenant(): void
    {
        $this->assertMatchesBaseline('raw_db_without_tenant', static function (string $path, string $code): array {
            $tables = array_filter(self::rawQueries($code), static fn (string $query): bool => preg_match('/tenant/i', $query) !== 1 && preg_match(self::WITHOUT_TENANT, $query) !== 1);

            return array_map(static fn (string $query): string => $path.': '.mb_substr((string) preg_replace('/\s+/', ' ', $query), 0, 120), $tables);
        });
    }

    public function test_a_query_without_tenant_is_found_next_to_one_with_it(): void
    {
        $code = <<<'PHP'
            <?php
            DB::table('a')->where('tenant_id', $tenant)->whereIn('b_id', DB::table('b')->select('id'))->get();
            DB::table('c')->where('note', 'a;b)')->update(['x' => fn () => 1]);
            PHP;

        $this->assertSame([
            "DB::table('a')->where('tenant_id', \$tenant)->whereIn('b_id', DB::table('b')->select('id'))->get()",
            "DB::table('b')->select('id')",
            "DB::table('c')->where('note', 'a;b)')->update(['x' => fn () => 1])",
        ], self::rawQueries($code));
    }

    public function test_the_whole_request_is_never_passed_on(): void
    {
        $this->assertMatchesBaseline('request_all', static fn (string $path, string $code): bool => preg_match('/\$request->all\(\)|request\(\)->all\(\)/', $code) === 1);
    }

    /**
     * Every `DB::table(...)` with the calls chained to it, up to the end of that expression.
     *
     * @return list<string>
     */
    private static function rawQueries(string $code): array
    {
        $tokens = PhpToken::tokenize($code);
        $queries = [];
        foreach ($tokens as $start => $token) {
            if ($token->text !== 'DB' || ($tokens[$start + 1]->text ?? '') !== '::' || ($tokens[$start + 2]->text ?? '') !== 'table') {
                continue;
            }
            $query = '';
            $depth = 0;
            foreach (array_slice($tokens, $start) as $part) {
                $depth += in_array($part->text, ['(', '[', '{'], true) ? 1 : (in_array($part->text, [')', ']', '}'], true) ? -1 : 0);
                if ($depth < 0 || ($depth === 0 && in_array($part->text, [';', ','], true))) {
                    break;
                }
                $query .= $part->text;
            }
            $queries[] = trim($query);
        }

        return $queries;
    }

    /**
     * @param  callable(string, string): (bool|array<int, string>)  $violates  true for the whole file, or what is wrong in it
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
            $wrong = $violates($path, (string) file_get_contents($file->getPathname()));
            array_push($found, ...array_values(is_array($wrong) ? $wrong : ($wrong ? [$path] : [])));
        }
        sort($found);
        $this->assertSame([], array_values(array_diff($found, $allowed)), 'New violation of the rule "'.$rule.'": fix it instead of adding it to the baseline.');
        $this->assertSame([], array_values(array_diff($allowed, $found)), 'Fixed: remove these entries from "'.$rule.'" in tests/Fixtures/conventions-baseline.json.');
    }
}
