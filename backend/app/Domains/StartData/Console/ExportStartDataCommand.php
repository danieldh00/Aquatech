<?php

namespace App\Domains\StartData\Console;

use App\Domains\StartData\StartDataExport;
use Illuminate\Console\Command;
use Symfony\Component\Console\Output\OutputInterface;

/** Writes the start data for a new production Hub to stdout, for `startgegevens:inlezen` on the other side of a pipe (servertaak 0030). */
final class ExportStartDataCommand extends Command
{
    protected $signature = 'startgegevens:exporteren';

    protected $description = 'Schrijf artikelen, leveranciers, prijzen en keuzes naar stdout voor een nieuwe productie-Hub (alleen lezen)';

    public function handle(StartDataExport $export): int
    {
        if (stream_isatty(STDOUT)) {
            $this->error('Dit commando schrijft bestanden onversleuteld weg en is alleen voor een pipe naar startgegevens:inlezen (servertaak 0030).');

            return self::FAILURE;
        }
        $export->write(function (string $line): void {
            $this->output->write($line."\n", false, OutputInterface::OUTPUT_RAW);
        });

        return self::SUCCESS;
    }
}
