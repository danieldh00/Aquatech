<?php

namespace App\Domains\Purchasing\Console;

use App\Domains\Purchasing\Shipments\Ais\ShipTracking;
use Illuminate\Console\Command;

/**
 * One round of ship tracking with aisstream.io (TAK-0088). The scheduler starts it hourly in the background, because
 * listening to the feed takes minutes; by hand it is the way to try the connection.
 */
final class TrackShipsCommand extends Command
{
    protected $signature = 'inkoop:schepen-volgen {--seconden=480 : Hoe lang naar de feed wordt geluisterd}';

    protected $description = 'Volg de schepen van open zendingen via aisstream.io en pas de verwachte aankomst aan';

    public function handle(ShipTracking $tracking): int
    {
        $result = $tracking->poll(max(5, (int) $this->option('seconden')));
        if ($result === null) {
            $this->info('Niets te doen: de koppeling staat uit of er zijn geen schepen om te volgen.');

            return self::SUCCESS;
        }
        $this->info("{$result['updated']} etappe(s) bijgewerkt.");
        if ($result['error'] !== null) {
            $this->error($result['error']);

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
