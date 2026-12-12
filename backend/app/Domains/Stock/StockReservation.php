<?php

namespace App\Domains\Stock;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * What an open work order or web order holds of an article; exactly one of the two owners is set.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $article_id
 * @property string|null $work_order_id
 * @property string|null $web_order_id
 * @property string $quantity
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class StockReservation extends Model
{
    use BelongsToTenant, HasUuids;

    /** @var list<string> */
    protected $fillable = ['article_id', 'work_order_id', 'web_order_id', 'quantity'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }
}
