<?php

namespace App\Domains\Monitoring\Health;

use Illuminate\Log\Logger;

/**
 * Log channel tap (config/logging.php): adds HealthLogHandler to the channel, so urgent lines also land in the health
 * log store (Melding: TAK-0314).
 */
final class AttachHealthLog
{
    public function __invoke(Logger $logger): void
    {
        $monolog = $logger->getLogger();
        if ($monolog instanceof \Monolog\Logger) {
            $monolog->pushHandler(new HealthLogHandler);
        }
    }
}
