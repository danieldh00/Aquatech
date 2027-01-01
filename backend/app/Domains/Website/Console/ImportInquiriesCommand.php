<?php

namespace App\Domains\Website\Console;

use App\Domains\Website\Transfer\InquiriesImport;
use App\Domains\Website\Transfer\WebsiteRefused;
use Generator;
use Illuminate\Console\Command;

/** Reads what visitors asked on aquatechservice.nl from stdin, from `website:aanvragen-exporteren` in the container of the website (ADR 0196). */
final class ImportInquiriesCommand extends Command
{
    protected $signature = 'website:aanvragen-inlezen';

    protected $description = 'Neem de aanvragen van aquatechservice.nl met hun foto\'s over van stdin; elke aanvraag komt er één keer in, alles of niets';

    public function handle(InquiriesImport $import): int
    {
        try {
            $result = $import->read($this->lines());
        } catch (WebsiteRefused $refused) {
            $this->error($refused->getMessage());

            return self::FAILURE;
        }
        $this->info("{$result['added']} aanvragen overgenomen met {$result['photos']} foto's; {$result['known']} stonden er al.");
        if ($result['lost'] > 0) {
            $this->warn("Bij {$result['lost']} aanvragen was de foto op de website niet meer te openen; dat staat bij de notitie.");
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
