<?php

namespace App\Domains\StartData\Console;

use App\Domains\StartData\ArticleDataExport;
use Illuminate\Console\Command;
use Symfony\Component\Console\Output\OutputInterface;

/** Writes the article data and the stock to stdout, for `artikelgegevens:overnemen` on the other side of a pipe (servertaak 0033). */
final class ExportArticleDataCommand extends Command
{
    protected $signature = 'artikelgegevens:exporteren';

    protected $description = 'Schrijf artikelen, leveranciers, prijzen en voorraad naar stdout voor een andere Hub (alleen lezen)';

    public function handle(ArticleDataExport $export): int
    {
        if (stream_isatty(STDOUT)) {
            $this->error('Dit commando schrijft bestanden onversleuteld weg en is alleen voor een pipe (servertaak 0033).');

            return self::FAILURE;
        }
        $export->write(function (string $line): void {
            $this->output->write($line."\n", false, OutputInterface::OUTPUT_RAW);
        });

        return self::SUCCESS;
    }
}
