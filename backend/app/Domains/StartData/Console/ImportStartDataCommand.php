<?php

namespace App\Domains\StartData\Console;

use App\Domains\StartData\StartDataImport;
use App\Domains\StartData\StartDataRefused;
use Generator;
use Illuminate\Console\Command;

/** Reads the start data of `startgegevens:exporteren` from stdin into a Hub that is still empty (servertaak 0030). */
final class ImportStartDataCommand extends Command
{
    protected $signature = 'startgegevens:inlezen';

    protected $description = 'Lees de startgegevens van een andere Hub van stdin in; alleen in een lege Hub, alles of niets';

    public function handle(StartDataImport $import): int
    {
        try {
            $counts = $import->read($this->lines());
        } catch (StartDataRefused $refused) {
            $this->error($refused->getMessage());

            return self::FAILURE;
        }
        $this->info(sprintf(
            'Ingelezen: %d artikelen, %d leveranciers, %d foto\'s en %d instellingen. De module Webshop staat uit.',
            $counts['articles'] ?? 0, $counts['suppliers'] ?? 0, $counts['article_images'] ?? 0, $counts['settings'] ?? 0,
        ));

        return self::SUCCESS;
    }

    /**
     * @return Generator<int, string>
     */
    private function lines(): Generator
    {
        while (($line = fgets(STDIN)) !== false) {
            yield $line;
        }
    }
}
