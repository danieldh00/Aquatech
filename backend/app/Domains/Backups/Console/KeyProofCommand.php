<?php

namespace App\Domains\Backups\Console;

use App\Domains\Backups\KeyProof;
use Illuminate\Console\Command;

/**
 * Without an option it stores the known value (daily, routes/console.php). With --controleren it only reads and prints one
 * word for servertaak 0022: `open`, `dicht` (another app key) or `ontbreekt` (a backup without the value).
 */
final class KeyProofCommand extends Command
{
    protected $signature = 'back-ups:sleutelproef {--controleren : Alleen lezen of de app-sleutel de opgeslagen waarde opent}';

    protected $description = 'Bewaar of controleer de proefwaarde die met de app-sleutel is versleuteld';

    public function handle(KeyProof $proof): int
    {
        if ($this->option('controleren') !== true) {
            $proof->store();

            return self::SUCCESS;
        }
        $state = match (true) {
            ! $proof->stored() => 'ontbreekt',
            $proof->opens() => 'open',
            default => 'dicht',
        };
        $this->line($state);

        return $state === 'dicht' ? self::FAILURE : self::SUCCESS;
    }
}
