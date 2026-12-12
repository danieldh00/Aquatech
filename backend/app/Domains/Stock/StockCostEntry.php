<?php

namespace App\Domains\Stock;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Which layer a movement used and at which price per unit (negative quantity = taken out), with the freight that went
 * along in cents over the whole quantity (ADR 0120; same sign as the quantity).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $movement_id
 * @property string $article_id
 * @property string|null $layer_id
 * @property string $quantity
 * @property int|null $unit_cost_cents
 * @property int|null $freight_cents
 * @property CarbonImmutable $created_at
 */
final class StockCostEntry extends Model
{
    use BelongsToTenant, HasUuids;

    public const null UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = ['movement_id', 'article_id', 'layer_id', 'quantity', 'unit_cost_cents', 'freight_cents', 'created_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime', 'unit_cost_cents' => 'integer', 'freight_cents' => 'integer'];
    }
}
