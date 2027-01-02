<?php

namespace App\Domains\StartData;

use App\Domains\Stock\StockTakeover;
use Illuminate\Support\Facades\DB;

/**
 * Writes the article data of this Hub (ArticleDataTables) and its stock as one JSON object per line, for `artikelgegevens:overnemen`
 * in a Hub that is in use already. First a fingerprint of every row, so the other side knows what differs before it changes
 * anything. Encrypted files are written decrypted: the output only goes into a pipe (servertaak 0033), never to a plain file.
 */
final class ArticleDataExport
{
    /** Another number than StartDataExport::FORMAT, so the two kinds are never mistaken for each other. */
    public const int FORMAT = 2;

    private const int PRINTS_PER_LINE = 1000;

    public function __construct(private readonly ArticleDataTables $tables, private readonly StartDataRows $rows, private readonly StockTakeover $stock) {}

    /**
     * @param  callable(string): void  $write  gets every line, without its line end
     */
    public function write(callable $write): void
    {
        // The first query of a connection sets the organisation (TenantDatabaseSession); the isolation level must come before any other.
        DB::select('select 1');
        DB::transaction(function () use ($write): void {
            // One moment for all tables, also while somebody works in this Hub. Not inside the transaction of a test.
            if (DB::transactionLevel() === 1) {
                DB::statement('set transaction isolation level repeatable read, read only');
            }
            $write(StartDataRows::json(['format' => self::FORMAT, 'migration' => StartDataExport::lastMigration(), 'equal_since' => $this->tables->equalSince(), 'notes' => $this->stock->notes()]));
            foreach (ArticleDataTables::all() as $table => $rules) {
                $made = $this->tables->made($table);
                foreach (array_chunk($this->tables->fingerprints($table, $rules), self::PRINTS_PER_LINE, true) as $prints) {
                    $write(StartDataRows::json(['prints' => $table, 'rows' => $prints, 'made' => array_intersect_key($made, $prints)]));
                }
            }
            $count = 0;
            foreach (ArticleDataTables::all() as $table => $rules) {
                foreach ($this->rows->of($table, $rules) as $row) {
                    $write(StartDataRows::json(['table' => $table, 'row' => $row]));
                    $count++;
                }
            }
            foreach ($this->stock->current() as $article => $stock) {
                $write(StartDataRows::json(['stock' => $article, ...$stock]));
                $count++;
            }
            $write(StartDataRows::json(['end' => $count]));
        });
    }
}
