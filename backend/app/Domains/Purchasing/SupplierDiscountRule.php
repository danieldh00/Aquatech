<?php

namespace App\Domains\Purchasing;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A purchase discount of a supplier for one article or one category with its subcategories (ADR 0127). It goes before
 * the discount of a price list and the supplier's default.
 *
 * @property string $id
 * @property string $supplier_id
 * @property string|null $article_id
 * @property string|null $category_id
 * @property string $discount_pct
 */
final class SupplierDiscountRule extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['supplier_id', 'article_id', 'category_id', 'discount_pct'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['discount_pct' => 'decimal:2'];
    }
}
