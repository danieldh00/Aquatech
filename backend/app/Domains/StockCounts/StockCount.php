<?php

namespace App\Domains\StockCounts;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A stock count (ADR 0030): year count or interim count, frozen on a reference date. At most one runs at a time.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $number
 * @property string $kind
 * @property string $status
 * @property CarbonImmutable $reference_date
 * @property int $reference_year
 * @property CarbonImmutable $frozen_at
 * @property list<string> $locations
 * @property int $threshold_cents
 * @property int $threshold_pct
 * @property string $note
 * @property array<string, mixed> $summary
 * @property string|null $created_by
 * @property string $created_by_name
 * @property CarbonImmutable|null $closed_at
 * @property string|null $closed_by
 * @property string $closed_by_name
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class StockCount extends Model
{
    use BelongsToTenant, HasUuids;

    public const string YEAR = 'jaar';

    public const string INTERIM = 'tussentijds';

    public const string COUNTING = 'tellen';

    public const string CLOSED = 'afgesloten';

    public const string CANCELLED = 'geannuleerd';

    /** @var list<string> */
    protected $fillable = ['number', 'kind', 'status', 'reference_date', 'reference_year', 'frozen_at', 'locations', 'threshold_cents', 'threshold_pct', 'note', 'summary', 'created_by', 'created_by_name'];

    /**
     * The default of the column, so a new count answers the same as one read back (Melding: TAK-0380).
     *
     * @var array<string, mixed>
     */
    protected $attributes = ['closed_by_name' => ''];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'reference_date' => 'immutable_date',
            'reference_year' => 'integer',
            'frozen_at' => 'immutable_datetime',
            'locations' => 'array',
            'threshold_cents' => 'integer',
            'threshold_pct' => 'integer',
            'summary' => 'array',
            'closed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<StockCountLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(StockCountLine::class, 'count_id');
    }
}
