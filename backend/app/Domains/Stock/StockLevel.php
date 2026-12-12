<?php

namespace App\Domains\Stock;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * The stock of one article: on hand, minimum, "order up to" and location (ADR 0030). Quantities are decimal text with
 * four decimals; calculate with Quantity. A row exists from the first booking or setting; no row = all zero.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $article_id
 * @property string $on_hand
 * @property string $min_qty
 * @property string|null $reorder_qty
 * @property string $location
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class StockLevel extends Model
{
    use BelongsToTenant, HasUuids;

    /** @var list<string> */
    protected $fillable = ['article_id', 'on_hand', 'min_qty', 'reorder_qty', 'location'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }
}
