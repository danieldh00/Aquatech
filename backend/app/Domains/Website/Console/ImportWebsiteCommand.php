<?php

namespace App\Domains\Website\Console;

use App\Domains\Website\Transfer\WebsiteImport;
use App\Domains\Website\Transfer\WebsiteRefused;
use Generator;
use Illuminate\Console\Command;

/** Reads aquatechservice.nl from stdin, from `website:exporteren` in the container of the website (ADR 0196). */
final class ImportWebsiteCommand extends Command
{
    protected $signature = 'website:inlezen {--overschrijven : Ook als de website al in deze Hub is aangepast; die wijzigingen gaan dan weg}';

    protected $description = 'Neem de inhoud, instellingen, cijfers en afbeeldingen van aquatechservice.nl over van stdin; vervangt wat er van de website staat, alles of niets';

    public function handle(WebsiteImport $import): int
    {
        try {
            $counts = $import->read($this->lines(), (bool) $this->option('overschrijven'));
        } catch (WebsiteRefused $refused) {
            $this->error($refused->getMessage());

            return self::FAILURE;
        }
        foreach ($counts as $table => $count) {
            $this->line(sprintf('%-16s %6d', $table, $count));
        }
        $this->info('De website is overgenomen. Elke rij, sleutel en afbeelding is teruggelezen en gelijk aan de website.');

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
