<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use SebastianBergmann\CodeCoverage\Data\ProcessedCodeCoverageData;
use SebastianBergmann\CodeCoverage\Serialization\Serializer;
use SebastianBergmann\CodeCoverage\Version;

/** .github/scripts/backend-coverage.php adds up the coverage of the parts of the tests and keeps the minimum on the total. */
final class BackendCoverageScriptTest extends TestCase
{
    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->folder = sys_get_temp_dir().'/backend-coverage-'.bin2hex(random_bytes(6));
        mkdir($this->folder);
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->folder.'/*') ?: []);
        rmdir($this->folder);
        parent::tearDown();
    }

    public function test_the_parts_count_together(): void
    {
        // Ten lines: each part runs another half of eight of them, so 80% together and 40% each.
        $this->part('1', [1, 2, 3, 4]);
        $this->part('2', [5, 6, 7, 8]);

        [$code, $text] = $this->report(80);
        $this->assertSame(0, $code, $text);
        $this->assertStringContainsString('2 delen samen: 80.0% (8 van 10 regels)', $text);
        $this->assertSame(1, $this->report(81)[0]);
    }

    public function test_a_line_that_two_parts_run_counts_once(): void
    {
        $this->part('1', [1, 2, 3, 4]);
        $this->part('2', [1, 2, 3, 4]);

        $this->assertStringContainsString('40.0% (4 van 10 regels)', $this->report(40)[1]);
    }

    public function test_no_coverage_at_all_fails(): void
    {
        $this->assertSame(1, $this->report(80)[0]);
    }

    /** @param list<int> $executed The lines of one file with ten lines that this part of the tests runs. */
    private function part(string $name, array $executed): void
    {
        $test = "Part{$name}::test";
        $data = new ProcessedCodeCoverageData;
        $lines = [];
        for ($line = 1; $line <= 10; $line++) {
            $lines[$line] = in_array($line, $executed, true) ? [1 => 1] : []; // test 1 ran it once
        }
        $data->setTestIds([1 => $test]);
        $data->setLineCoverage(['Team/Rights.php' => $lines]);
        (new Serializer)->write("{$this->folder}/{$name}.cov", [
            'buildInformation' => [
                'timestamp' => 'now',
                'runtime' => ['name' => 'PHP', 'version' => PHP_VERSION, 'vendorUrl' => ''],
                'phpCodeCoverage' => ['version' => Version::id(), 'serializationFormat' => Serializer::SERIALIZATION_FORMAT, 'driverInformation' => ['name' => 'PCOV', 'version' => '1']],
            ],
            'basePath' => dirname(__DIR__, 2).'/app/Domains',
            'codeCoverage' => $data,
            'testResults' => [$test => ['size' => 'unknown', 'status' => 'success', 'time' => 0.0]],
        ]);
    }

    /** @return array{int, string} */
    private function report(int $minimum): array
    {
        $root = dirname(__DIR__, 3);
        exec('cd '.escapeshellarg($root.'/backend').' && '.escapeshellarg(PHP_BINARY).' ../.github/scripts/backend-coverage.php '.escapeshellarg($this->folder)." {$minimum} 2>&1", $lines, $code);

        return [$code, implode("\n", $lines)];
    }
}
