<?php

/**
 * backend-test-parts.php <part> <parts>: writes the test files of one part of the backend tests, one path per line, for
 * `phpunit --test-files-file`. Run it in backend/. Each file is in exactly one part. The largest file goes first, to the part
 * with the least work so far: the size of a file follows its running time well enough (4 parts of about 5 minutes each,
 * measured 2027-01-01), so there is no list of times to keep up to date.
 * Test: backend/tests/Unit/BackendTestPartsScriptTest.php.
 */
$part = (int) ($argv[1] ?? 0);
$parts = (int) ($argv[2] ?? 0);
if ($part < 1 || $part > $parts) {
    fwrite(STDERR, "Usage: backend-test-parts.php <part, from 1> <parts>\n");
    exit(1);
}

$sizes = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator('tests', FilesystemIterator::SKIP_DOTS)) as $file) {
    // The same files as the two test suites in phpunit.xml.
    if (preg_match('#^tests/(Unit|Feature)/.*Test\.php$#', $file->getPathname()) === 1) {
        $sizes[$file->getPathname()] = $file->getSize();
    }
}
// The same order on every machine: by size, equal sizes by name.
ksort($sizes);
arsort($sizes);

$work = array_fill(1, $parts, 0);
foreach ($sizes as $path => $size) {
    $least = array_search(min($work), $work, true);
    $work[$least] += $size;
    if ($least === $part) {
        echo $path, "\n";
    }
}
