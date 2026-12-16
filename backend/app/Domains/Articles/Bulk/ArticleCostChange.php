<?php

namespace App\Domains\Articles\Bulk;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A purchase price of an article that waits for its effective date (bulk price change with a date, TAK-0092). At most
 * one per article; the hourly round applies it.
 *
 * @property string $id
 * @property string $article_id
 * @property CarbonImmutable $effective_on
 * @property int $cost_price_cents
 * @property string|null $created_by
 */
final class ArticleCostChange extends Model
{
    use BelongsToTenant, HasUuids;

    protected $fillable = ['article_id', 'effective_on', 'cost_price_cents', 'created_by'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['effective_on' => 'immutable_date', 'cost_price_cents' => 'integer'];
    }
}
