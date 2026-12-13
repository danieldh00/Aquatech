<?php

namespace App\Domains\Webshop\Insights;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * How many times a step of the purchase funnel was reached on one day (Amsterdam), counters only.
 *
 * @property string $id
 * @property string $tenant_id
 * @property CarbonImmutable $day
 * @property string $step
 * @property int $hits
 */
final class FunnelDay extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'shop_funnel_days';

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['day' => 'immutable_date', 'hits' => 'integer'];
    }
}
