<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** .github/scripts/backend-test-parts.php divides the tests over the parallel jobs of app-ci.yml. A file in no part would never be tested. */
final class BackendTestPartsScriptTest extends TestCase
{
    #[DataProvider('numbers')]
    public function test_every_test_file_is_in_exactly_one_part(int $parts): void
    {
        $divided = [];
        for ($part = 1; $part <= $parts; $part++) {
            [$code, $files] = $this->divide($part, $parts);
            $this->assertSame(0, $code);
            $this->assertNotEmpty($files);
            $divided = [...$divided, ...$files];
        }
        sort($divided);

        // PHPUnit itself says which files belong to the test suites.
        exec('cd '.escapeshellarg(dirname(__DIR__, 2)).' && vendor/bin/phpunit --list-test-files', $lines);
        preg_match_all('#\btests/\S+\.php$#m', implode("\n", $lines), $all);
        $expected = $all[0];
        sort($expected);

        $this->assertGreaterThan(100, count($expected));
        $this->assertSame($expected, $divided);
    }

    /** @return array<string, array{int}> */
    public static function numbers(): array
    {
        return ['one part' => [1], 'four parts' => [4], 'seven parts' => [7]];
    }

    public function test_a_part_that_does_not_exist_is_refused(): void
    {
        $this->assertSame(1, $this->divide(0, 4)[0]);
        $this->assertSame(1, $this->divide(5, 4)[0]);
    }

    /** @return array{int, list<string>} */
    private function divide(int $part, int $parts): array
    {
        $root = dirname(__DIR__, 3);
        exec('cd '.escapeshellarg($root.'/backend').' && '.escapeshellarg(PHP_BINARY)." ../.github/scripts/backend-test-parts.php {$part} {$parts} 2>/dev/null", $lines, $code);

        return [$code, $lines];
    }
}
