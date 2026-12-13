<?php

namespace App\Domains\Logboek\Listeners;

use App\Domains\Logboek\AppLog;
use Illuminate\Queue\Events\JobFailed;

/** A failed background job becomes a "taak" line with the job name and the described exception (a database error without SQL). */
final class LogFailedJob
{
    public function __construct(private readonly AppLog $log) {}

    public function handle(JobFailed $event): void
    {
        $this->log->record('error', 'taak', $event->job->resolveName().' mislukt: '.AppLog::describe($event->exception), data: ['wachtrij' => $event->job->getQueue()]);
    }
}
