<?php

namespace App\Domains\StockCounts;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One input of a counter, kept for the report. The client key makes a repeated send harmless.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $count_id
 * @property string $line_id
 * @property string $client_id
 * @property string $quantity
 * @property CarbonImmutable $counted_at
 * @property string|null $user_id
 * @property string $user_name
 */
final class StockCountEntry extends Model
{
    use BelongsToTenant, HasUuids;

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['count_id', 'line_id', 'client_id', 'quantity', 'counted_at', 'user_id', 'user_name'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['counted_at' => 'immutable_datetime'];
    }
}
