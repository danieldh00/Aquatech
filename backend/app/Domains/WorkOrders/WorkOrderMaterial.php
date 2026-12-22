<?php

namespace App\Domains\WorkOrders;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Material used on a work order (ADR 0080): positive = used, negative = returned. Registering reserves
 * the material; it leaves the stock when the nacalculatie is made final (ADR 0170). `stock_article_id` and `stock_booked`
 * are what a line took from stock before that rule.
 * `unit_price_cents` (excl. VAT) and `vat_rate` are its own price on an invoice without a quote, else the article's.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $work_order_id
 * @property string|null $user_id
 * @property string $user_name
 * @property CarbonImmutable $used_on
 * @property string|null $article_id
 * @property string $code
 * @property string $description
 * @property string $unit
 * @property int $quantity_hundredths
 * @property int|null $unit_price_cents
 * @property int|null $vat_rate
 * @property string $note
 * @property string|null $client_id
 * @property string|null $stock_article_id
 * @property int $stock_booked
 * @property string|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class WorkOrderMaterial extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'work_order_materials';

    public const array COLUMNS = [
        'id', 'work_order_id', 'user_id', 'user_name', 'used_on', 'article_id', 'code', 'description', 'unit', 'quantity_hundredths', 'unit_price_cents', 'vat_rate', 'note',
        'client_id', 'stock_article_id', 'stock_booked', 'created_by', 'created_at', 'updated_at',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['code' => '', 'description' => '', 'unit' => '', 'note' => '', 'user_name' => '', 'stock_booked' => 0, 'stock_article_id' => null, 'article_id' => null];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'used_on' => 'immutable_date',
            'quantity_hundredths' => 'integer',
            'unit_price_cents' => 'integer',
            'vat_rate' => 'integer',
            'stock_booked' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
