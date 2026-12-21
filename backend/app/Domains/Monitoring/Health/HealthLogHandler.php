<?php

namespace App\Domains\Monitoring\Health;

use Monolog\Handler\AbstractProcessingHandler;
use Monolog\Level;
use Monolog\LogRecord;

/**
 * Monolog handler for the health API (Melding: TAK-0314): copies log records of level error and higher into the
 * health log store (HealthLog scrubs them). Lower levels never reach it. Bubbles, so the file log keeps every line.
 */
final class HealthLogHandler extends AbstractProcessingHandler
{
    public function __construct()
    {
        parent::__construct(Level::Error, true);
    }

    protected function write(LogRecord $record): void
    {
        app(HealthLog::class)->record(strtolower($record->level->getName()), $record->message, $record->context);
    }
}
