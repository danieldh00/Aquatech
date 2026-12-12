<?php

namespace App\Domains\Purchasing;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * The last price of an article from a price list of a supplier.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $article_id
 * @property string $supplier_id
 * @property string|null $price_list_id
 * @property int|null $gross_price_cents
 * @property string|null $discount_pct
 * @property int $cost_price_cents
 * @property CarbonImmutable $applied_at
 */
final class SupplierPrice extends Model
{
    use BelongsToTenant, HasUuids;

    /** @var list<string> */
    protected $fillable = ['article_id', 'supplier_id', 'price_list_id', 'gross_price_cents', 'discount_pct', 'cost_price_cents', 'applied_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'gross_price_cents' => 'integer',
            'discount_pct' => 'decimal:2',
            'cost_price_cents' => 'integer',
            'applied_at' => 'immutable_datetime',
        ];
    }
}
