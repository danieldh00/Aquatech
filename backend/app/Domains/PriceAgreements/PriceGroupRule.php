<?php

namespace App\Domains\PriceAgreements;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One cell of the Prijsafspraken matrix: the adjustment of a price group on a category, signed in basis points
 * (-1500 = 15% discount, +1000 = 10% surcharge, 0 = explicitly nothing). A sub-category without a row inherits.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $price_group_id
 * @property string $category_id
 * @property int $adjustment_bp
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class PriceGroupRule extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'price_group_rules';

    /** Largest discount (90,00%) and largest surcharge (100,00%). */
    public const int MIN_BP = -9000;

    public const int MAX_BP = 10000;

    /** @var list<string> */
    protected $fillable = ['price_group_id', 'category_id', 'adjustment_bp'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'adjustment_bp' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
