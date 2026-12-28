<?php

namespace App\Support\Database;

use Illuminate\Support\Facades\DB;

/**
 * Removes expired rows of the database cache. Laravel only removes a row when its own key is read again, and an AI report,
 * a saved answer, a mail preview or the counter of a visitor has a key nobody reads twice: those rows (some with customer
 * data) stayed for good and went into every backup (Melding: TAK-0527). `cache_locks` needs nothing: the lock itself
 * removes its expired rows.
 */
final class ExpiredCacheRows
{
    private const int CHUNK = 1000;

    /** Returns how many rows were removed; in portions, so a big backlog never holds one long lock. */
    public function prune(): int
    {
        if (config('cache.stores.database.driver') !== 'database') {
            return 0;
        }
        $connection = config('cache.stores.database.connection');
        $table = config()->string('cache.stores.database.table');
        $database = DB::connection(is_string($connection) ? $connection : null);
        $now = now()->getTimestamp();
        $removed = 0;
        do {
            $keys = $database->table($table)->where('expiration', '<=', $now)->limit(self::CHUNK)->pluck('key')->all();
            // The moment again: a row that was renewed in between stays.
            $removed += $database->table($table)->whereIn('key', $keys)->where('expiration', '<=', $now)->delete();
        } while (count($keys) === self::CHUNK);

        return $removed;
    }
}
