<?php

namespace App\Domains\Purchasing;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A price from a price list that takes effect later (ADR 0127): at most one per article and supplier. The hourly
 * round applies it on its effective date, as if the list was read that day.
 *
 * @property string $id
 * @property string $supplier_id
 * @property string $article_id
 * @property string|null $price_list_id
 * @property CarbonImmutable $effective_on
 * @property string $supplier_sku
 * @property int|null $gross_price_cents
 * @property string|null $discount_pct
 * @property int $cost_price_cents
 * @property int|null $order_qty
 * @property int|null $lead_days
 * @property string|null $created_by
 */
final class SupplierPriceChange extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['supplier_id', 'article_id', 'price_list_id', 'effective_on', 'supplier_sku', 'gross_price_cents', 'discount_pct', 'cost_price_cents', 'order_qty', 'lead_days', 'created_by'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'effective_on' => 'immutable_date',
            'gross_price_cents' => 'integer',
            'discount_pct' => 'decimal:2',
            'cost_price_cents' => 'integer',
            'order_qty' => 'integer',
            'lead_days' => 'integer',
        ];
    }
}
