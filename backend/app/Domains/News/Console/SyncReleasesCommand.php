<?php

namespace App\Domains\News\Console;

use App\Domains\News\ReleaseSync;
use Illuminate\Console\Command;
use Throwable;

/**
 * Brings the version log of the page Nieuws up to date from the release notes file. The scheduler runs it every hour,
 * so a new version shows up without anyone doing something. Safe to run more than once.
 */
final class SyncReleasesCommand extends Command
{
    protected $signature = 'nieuws:versies-bijwerken
        {--droog : Alleen tellen, niets schrijven}';

    protected $description = 'Zet de releasenotes van de app in het versielogboek van Nieuws';

    public function handle(ReleaseSync $sync): int
    {
        try {
            $counts = $sync->run((bool) $this->option('droog'));
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
        $this->table(['Wat', 'Aantal'], [['Versies in het bestand', $counts['versions']], ['Nieuw', $counts['new']], ['Bijgewerkt', $counts['updated']]]);

        return self::SUCCESS;
    }
}
