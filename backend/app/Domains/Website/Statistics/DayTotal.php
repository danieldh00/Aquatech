<?php

namespace App\Domains\Website\Statistics;

use App\Support\Tenancy\BelongsToTenant;
use App\Support\Tenancy\Tenancy;
use BackedEnum;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * How often something happened on one day. As with PageView only totals, so that it needs no permission itself.
 *
 * @property string $day
 * @property string $event
 * @property int $times
 */
#[Unguarded]
abstract class DayTotal extends Model
{
    use BelongsToTenant, HasUuids;

    public $timestamps = false;

    /** @param  literal-string  $next  The new number in SQL; it names the table, because the new row has the column too. */
    protected static function addOne(BackedEnum $event, string $next): void
    {
        static::query()->upsert(
            ['day' => Date::now(PageView::ZONE)->toDateString(), 'event' => $event->value, 'times' => 1, 'tenant_id' => app(Tenancy::class)->id()],
            ['tenant_id', 'day', 'event'],
            ['times' => DB::raw($next)],
        );
    }
}
