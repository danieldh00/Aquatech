<?php

namespace App\Support\ApiToken;

use FilesystemIterator;
use Illuminate\Support\Facades\File;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Removes expired files of the `file` cache store. The machine APIs count calls per client address there
 * (RequireHashedApiToken), two files per address, and Laravel only removes an expired file when its own key is read
 * again. A cache file starts with its expiry as a unix time of ten digits; "forever" is 9999999999 and stays. Anything
 * that is not a cache file stays too.
 */
final class ExpiredCacheFiles
{
    /** The shape of a cache file in `aa/bb/<sha1>` below the store's directory. */
    private const string NAME = '/^[0-9a-f]{40}$/';

    private const int DIRECTORY_IDLE_SECONDS = 3600;

    public function __construct(private readonly ?string $directory = null) {}

    /** Returns how many files were removed; a directory that has been empty for an hour goes as well. */
    public function prune(): int
    {
        $directory = $this->directory ?? config('cache.stores.file.path');
        if (! is_string($directory) || ! is_dir($directory)) {
            return 0;
        }
        $removed = 0;
        $now = now()->getTimestamp();
        $entries = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
            RecursiveIteratorIterator::CATCH_GET_CHILD,
        );
        /** @var SplFileInfo $entry */
        foreach ($entries as $entry) {
            if ($entry->isLink()) {
                continue;
            }
            if ($entry->isDir()) {
                // Fails on a directory that still holds files, which is what we want. Not right after its last file
                // went: a request may be writing the next one.
                if ((int) @filemtime($entry->getPathname()) < time() - self::DIRECTORY_IDLE_SECONDS) {
                    @rmdir($entry->getPathname());
                }

                continue;
            }
            if (preg_match(self::NAME, $entry->getFilename()) === 1 && $this->expired($entry->getPathname(), $now) && File::delete($entry->getPathname())) {
                $removed++;
            }
        }

        return $removed;
    }

    private function expired(string $path, int $now): bool
    {
        // A file can disappear between the listing and the read: another request removed it.
        $expiry = @file_get_contents($path, false, null, 0, 10);

        return is_string($expiry) && preg_match('/^\d{10}$/', $expiry) === 1 && (int) $expiry <= $now;
    }
}
