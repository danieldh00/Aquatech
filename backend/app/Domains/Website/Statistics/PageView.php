<?php

namespace App\Domains\Website\Statistics;

use App\Support\Tenancy\BelongsToTenant;
use App\Support\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * How often a page was shown on one day. Only totals: no address, browser or number of the visitor is kept, so nobody
 * can be followed.
 *
 * @property string $day
 * @property string $path
 * @property string $source
 * @property int $views
 * @property int $visits only in the sums of Kpis
 */
#[Unguarded]
final class PageView extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'site_page_views';

    /** The days are those of the office. */
    public const string ZONE = 'Europe/Amsterdam';

    public $timestamps = false;

    /** @param  Source|null  $source  Null for a next page of the same visit. */
    public static function add(string $path, ?Source $source): void
    {
        self::query()->upsert(
            ['day' => Date::now(self::ZONE)->toDateString(), 'path' => $path, 'source' => $source->value ?? '', 'views' => 1, 'tenant_id' => app(Tenancy::class)->id()],
            ['tenant_id', 'day', 'path', 'source'],
            ['views' => DB::raw('site_page_views.views + 1')],
        );
    }
}
