<?php

namespace App\Domains\Website\Clarity;

use App\Domains\Website\Statistics\PageView;
use App\Domains\Website\WebsiteAddress;
use App\Support\Tenancy\Tenancy;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * Runs every fifteen minutes and keeps the figures of a day in the first round after midnight. Clarity answers over the last 24 hours, so
 * later on the day the hours shift along.
 */
final readonly class ClarityUpdate
{
    /** Every round takes two of the ten questions that Clarity answers per day. */
    private const int HOURS_BETWEEN = 6;

    public function __construct(private ClarityApi $clarity, private Tenancy $tenancy) {}

    public function run(): void
    {
        $day = Date::now(PageView::ZONE)->subDay()->toDateString();
        // A copy of the website on another server would use up the questions of the real one.
        if (! WebsiteAddress::isLive() || ! $this->clarity->isReady() || ClarityDay::query()->where('day', $day)->exists()
            || ! Cache::add("clarity.asked.{$this->tenancy->id()}", true, now()->addHours(self::HOURS_BETWEEN))) {
            return;
        }
        try {
            ['rows' => $rows, 'missing' => $missing] = $this->clarity->lastDay();
        } catch (ClarityFailed $failed) {
            Cache::forever($this->errorKey(), $failed->getMessage());

            return;
        }
        DB::transaction(static function () use ($day, $rows): void {
            foreach ($rows as $path => $row) {
                ClarityDay::query()->create(['day' => $day, 'path' => $path, ...$row]);
            }
        });
        if ($missing === []) {
            $this->forgetError();
        } else {
            Cache::forever($this->errorKey(), 'Clarity gaf niet alles. Wat ontbrak, telt hieronder als nul: '.implode(', ', $missing).'.');
        }
    }

    /** What was wrong in the last round, for the screen; gone when it works again. */
    public function error(): ?string
    {
        $error = Cache::get($this->errorKey());

        return is_string($error) ? $error : null;
    }

    public function forgetError(): void
    {
        Cache::forget($this->errorKey());
    }

    private function errorKey(): string
    {
        return "clarity.error.{$this->tenancy->id()}";
    }
}
