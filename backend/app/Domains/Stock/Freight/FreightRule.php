<?php

namespace App\Domains\Stock\Freight;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * The freight rule of one article (or article group) or one category (ADR 0120): a percentage of the purchase value,
 * or a number of units per freight unit. No row = the level above decides.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string|null $article_id
 * @property string|null $category_id
 * @property string $mode
 * @property int|null $pct_bp
 * @property string|null $per_quantity
 * @property string $unit
 */
final class FreightRule extends Model
{
    use BelongsToTenant, HasUuids;

    /** @var list<string> */
    protected $fillable = ['article_id', 'category_id', 'mode', 'pct_bp', 'per_quantity', 'unit'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['pct_bp' => 'integer'];
    }
}
