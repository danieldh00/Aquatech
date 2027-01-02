<?php

namespace App\Domains\Articles\PumpCurves;

use App\Domains\Articles\Article;
use App\Support\Queue\LongQueue;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Reads the pump curves of a series for its new sub-articles: one request for all that wait (Melding: TAK-0668). */
final class ReadSeriesCurvesJob implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 150;

    public int $uniqueFor = 3600;

    public function __construct(public readonly string $groupId)
    {
        $this->onConnection(LongQueue::connection());
    }

    public function uniqueId(): string
    {
        return $this->groupId;
    }

    public function handle(NewSubItemCurves $curves): void
    {
        $group = Article::query()->find($this->groupId);
        if ($group !== null) {
            $curves->read($group);
        }
    }

    public function failed(\Throwable $error): void
    {
        app(NewSubItemCurves::class)->giveUp($this->groupId, 'Klik op "Uit PDF lezen".');
    }
}
