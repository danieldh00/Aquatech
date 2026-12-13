<?php

namespace App\Domains\Webshop\StockAlerts;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A visitor who wants a mail when an article is back in stock.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $article_id
 * @property string $email
 * @property CarbonImmutable $created_at
 */
final class StockAlert extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'shop_stock_alerts';

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }
}
