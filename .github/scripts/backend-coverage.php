<?php

/**
 * backend-coverage.php <folder> <minimum>: adds up the coverage of all parts of the backend tests (the files *.cov that
 * `--coverage-php` wrote) and fails when the total of executed lines is below the minimum percentage. Run it in backend/.
 * Test: backend/tests/Unit/BackendCoverageScriptTest.php.
 */

use SebastianBergmann\CodeCoverage\Report\Facade;
use SebastianBergmann\CodeCoverage\Serialization\Merger;

require 'vendor/autoload.php';
ini_set('memory_limit', '3G');

$files = glob(($argv[1] ?? '').'/*.cov') ?: [];
$minimum = (float) ($argv[2] ?? 0);
if ($files === [] || $minimum <= 0) {
    fwrite(STDERR, "Usage: backend-coverage.php <folder with *.cov> <minimum percentage>\n");
    exit(1);
}

$summary = Facade::fromSerializedData((new Merger)->merge($files))->summary();
$executed = $summary->numberOfExecutedLines();
$lines = $summary->numberOfExecutableLines();
$percentage = $lines > 0 ? $executed / $lines * 100 : 0.0;
printf("Dekking van %d delen samen: %.1f%% (%d van %d regels), minimaal %s%%.\n", count($files), $percentage, $executed, $lines, $minimum);
exit($percentage >= $minimum ? 0 : 1);
