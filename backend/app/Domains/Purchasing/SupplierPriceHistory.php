<?php

namespace App\Domains\Purchasing;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One purchase price of an article at a supplier that took effect (TAK-0065): from a price list, typed on the
 * article, or from a receipt or invoice. The current price lives on the supplier link; this is the trail behind it.
 *
 * @property string $id
 * @property string $article_id
 * @property string $supplier_id
 * @property string|null $price_list_id
 * @property string $source
 * @property CarbonImmutable $effective_on
 * @property int|null $gross_price_cents
 * @property string|null $discount_pct
 * @property int $cost_price_cents
 * @property string|null $created_by
 */
final class SupplierPriceHistory extends Model
{
    use BelongsToTenant, HasUuids;

    public const string LIST = 'prijslijst';

    public const string MANUAL = 'handmatig';

    /** From a receipt or an invoice (Melding: TAK-0532). */
    public const string PURCHASE = 'inkoop';

    protected $table = 'supplier_price_history';

    protected $fillable = ['article_id', 'supplier_id', 'price_list_id', 'source', 'effective_on', 'gross_price_cents', 'discount_pct', 'cost_price_cents', 'created_by'];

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
        ];
    }
}
