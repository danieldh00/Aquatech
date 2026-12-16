<?php

namespace App\Domains\Articles;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A packaging of an article (a box of 10, a pallet of 40 boxes). Stock stays in the base unit; `factor` is the number
 * of base units, derived when saving. Empty prices = factor x the price per unit.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $article_id
 * @property string $code
 * @property string $name
 * @property string|null $parent_id
 * @property int|null $parent_qty
 * @property int $factor
 * @property int|null $sale_price_cents
 * @property int|null $business_price_cents
 * @property string|null $ean
 * @property string $audience
 * @property bool $active
 * @property string $location
 * @property int $sort
 */
final class ArticlePackaging extends Model
{
    use BelongsToTenant, HasUuids;

    /** Who may buy the packaging. */
    public const array AUDIENCES = ['iedereen', 'zakelijk', 'groothandel'];

    /** A packaging of a packaging of a packaging at most. */
    public const int MAX_LEVELS = 3;

    /** @var list<string> */
    protected $fillable = ['code', 'name', 'parent_qty', 'factor', 'sale_price_cents', 'business_price_cents', 'ean', 'audience', 'active', 'location', 'sort'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'parent_qty' => 'integer',
            'factor' => 'integer',
            'sale_price_cents' => 'integer',
            'business_price_cents' => 'integer',
            'active' => 'boolean',
            'sort' => 'integer',
        ];
    }
}
