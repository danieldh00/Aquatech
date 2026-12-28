<?php

namespace App\Domains\StockCounts;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One article on the frozen list of a count: expected quantity and price per unit at freezing, the last counted
 * quantity and, after closing, the difference that was booked. Quantities are decimal text.
 *
 * @phpstan-import-type Goods from OffShelf
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $count_id
 * @property string $article_id
 * @property string $code
 * @property string $name
 * @property string $unit
 * @property string $ean
 * @property string $location
 * @property string $expected_qty
 * @property int|null $unit_cost_cents
 * @property string $cost_source
 * @property string|null $counted_qty
 * @property CarbonImmutable|null $counted_at
 * @property string|null $counted_by
 * @property string $counted_by_name
 * @property string $status
 * @property string|null $resolution
 * @property string|null $expected_at_count
 * @property string|null $moved_since
 * @property list<Goods>|null $off_shelf
 * @property string|null $difference
 * @property string|null $movement_id
 */
final class StockCountLine extends Model
{
    use BelongsToTenant, HasUuids;

    public const string OPEN = 'open';

    public const string COUNTED = 'geteld';

    public const string RECOUNT = 'hertellen';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['count_id', 'article_id', 'code', 'name', 'unit', 'ean', 'location', 'expected_qty', 'unit_cost_cents', 'cost_source'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['unit_cost_cents' => 'integer', 'counted_at' => 'immutable_datetime', 'off_shelf' => 'array'];
    }
}
