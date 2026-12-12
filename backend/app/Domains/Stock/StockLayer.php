<?php

namespace App\Domains\Stock;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A FIFO layer: a received quantity with its purchase price per unit (cents, empty = unknown) and what is left of it,
 * plus the freight of the whole received quantity (cents, ADR 0120).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $article_id
 * @property string|null $movement_id
 * @property CarbonImmutable $received_at
 * @property string $quantity
 * @property string $remaining
 * @property int|null $unit_cost_cents
 * @property string $source
 * @property int|null $freight_cents
 * @property string $freight_source
 * @property CarbonImmutable $created_at
 */
final class StockLayer extends Model
{
    use BelongsToTenant, HasUuids;

    public const null UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = ['article_id', 'movement_id', 'received_at', 'quantity', 'remaining', 'unit_cost_cents', 'source', 'freight_cents', 'freight_source', 'created_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['received_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime', 'unit_cost_cents' => 'integer', 'freight_cents' => 'integer'];
    }
}
