<?php

namespace App\Domains\Articles;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A supplier of an article: its article number there, purchase price (empty = that of the article), order multiple
 * and lead time. At most one link per article is preferred.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $article_id
 * @property string $supplier_id
 * @property string $supplier_sku
 * @property int|null $cost_price_cents
 * @property int $order_qty
 * @property int|null $lead_days
 * @property int|null $lead_days_min
 * @property bool $preferred
 * @property string $supplier_product_name
 * @property string $supplier_note
 */
final class ArticleSupplier extends Model
{
    use BelongsToTenant, HasUuids;

    /** @var list<string> */
    protected $fillable = ['supplier_id', 'supplier_sku', 'cost_price_cents', 'order_qty', 'lead_days', 'lead_days_min', 'preferred', 'supplier_product_name', 'supplier_note'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cost_price_cents' => 'integer',
            'order_qty' => 'integer',
            'lead_days' => 'integer',
            'lead_days_min' => 'integer',
            'preferred' => 'boolean',
        ];
    }

    /**
     * @return HasMany<ArticleSupplierPack, $this>
     */
    public function packs(): HasMany
    {
        return $this->hasMany(ArticleSupplierPack::class)->orderBy('sort')->orderBy('qty');
    }
}
