<?php

namespace App\Domains\Webshop;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Discount for business customers on one article category (ADR 0045), in basis points.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $category_id
 * @property int $discount_bp
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class CategoryDiscount extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'shop_category_discounts';

    /** Highest discount: 90,00%. */
    public const int MAX_BP = 9000;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'discount_bp' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * Every discount by category id.
     *
     * @return array<string, int>
     */
    public static function byCategory(): array
    {
        $map = [];
        foreach (self::query()->select(['category_id', 'discount_bp'])->get() as $row) {
            $map[$row->category_id] = $row->discount_bp;
        }

        return $map;
    }
}
