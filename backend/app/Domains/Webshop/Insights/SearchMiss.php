<?php

namespace App\Domains\Webshop\Insights;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A search term of the shop without a result, with the number of times it was searched (only the term, never who).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $term
 * @property int $hits
 * @property CarbonImmutable $first_at
 * @property CarbonImmutable $last_at
 */
final class SearchMiss extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'shop_search_misses';

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['hits' => 'integer', 'first_at' => 'immutable_datetime', 'last_at' => 'immutable_datetime'];
    }
}
