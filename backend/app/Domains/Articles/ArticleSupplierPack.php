<?php

namespace App\Domains\Articles;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A purchase pack of an article at one supplier (box, bag): its content in pieces, its own article number and its
 * price per pack. The article itself stays in pieces; the pack only decides how an order is split.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $article_supplier_id
 * @property string $name
 * @property int $qty
 * @property string $supplier_sku
 * @property int|null $cost_price_cents
 * @property int $sort
 */
final class ArticleSupplierPack extends Model
{
    use BelongsToTenant, HasUuids;

    /** @var list<string> */
    protected $fillable = ['name', 'qty', 'supplier_sku', 'cost_price_cents', 'sort'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['qty' => 'integer', 'cost_price_cents' => 'integer', 'sort' => 'integer'];
    }
}
