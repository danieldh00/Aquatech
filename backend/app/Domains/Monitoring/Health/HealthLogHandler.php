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
    /**
     * The time object of the record written last. A `stack` channel of two tapped channels (for example
     * `daily,stderr`) hands each of these handlers its own shallow clone of one record, sharing that object; it is
     * stored once.
     *
     * @var \WeakReference<\DateTimeImmutable>|null
     */
    private static ?\WeakReference $last = null;

    public function __construct()
    {
        parent::__construct(Level::Error, true);
    }

    protected function write(LogRecord $record): void
    {
        if (self::$last?->get() === $record->datetime) {
            return;
        }
        self::$last = \WeakReference::create($record->datetime);
        app(HealthLog::class)->record(strtolower($record->level->getName()), $record->message, $record->context);
    }
}
