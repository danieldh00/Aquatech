<?php

namespace App\Domains\StartData\Console;

use App\Domains\StartData\ArticleDataTakeover;
use App\Domains\StartData\StartDataRefused;
use Generator;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;

/** Reads the article data of `artikelgegevens:exporteren` from stdin into a Hub that is in use (servertaak 0033). */
final class TakeOverArticleDataCommand extends Command
{
    protected $signature = 'artikelgegevens:overnemen
        {--proef : Doe alles en draai het weer terug; laat zien wat er zou veranderen}
        {--vervangen : Vervang ook wat in deze Hub zelf aan artikelen of voorraad is gewijzigd}
        {--terugzetten : De gegevens zijn van deze Hub zelf, van voor het overnemen}';

    protected $description = 'Maak artikelen, leveranciers, prijzen en voorraad gelijk aan die van een andere Hub (van stdin); alles of niets';

    public function handle(ArticleDataTakeover $takeover): int
    {
        try {
            $report = $takeover->run($this->lines(), $this->option('proef') === true, $this->option('vervangen') === true, $this->option('terugzetten') === true);
        } catch (StartDataRefused $refused) {
            $this->error($refused->getMessage());

            return self::FAILURE;
        } catch (QueryException $failed) {
            // Not its own message: that holds the whole row, files included.
            $this->error('De database weigerde een wijziging; er is niets gewijzigd. '.mb_substr($failed->getPrevious()?->getMessage() ?? '', 0, 500));

            return self::FAILURE;
        }
        foreach ($report->lines() as $line) {
            $this->line($line);
        }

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
