<?php

namespace App\Domains\Webshop\Orders;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One line of a webshop order (ADR 0046): what was priced when the order was placed.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $web_order_id
 * @property int $position
 * @property string|null $article_id
 * @property string $code
 * @property string $base_code
 * @property string $name
 * @property string $unit
 * @property int $qty
 * @property int $stock_per
 * @property int $vat_rate
 * @property int $unit_excl_cents
 * @property int $unit_incl_cents
 * @property int $line_excl_cents
 * @property int $line_incl_cents
 * @property string|null $quote_line_id the quote line this line came from (TAK-0144)
 * @property int|null $quote_hundredths the quantity of that quote line it covers, in hundredths
 */
final class WebOrderLine extends Model
{
    use BelongsToTenant, HasUuids;

    public const array COLUMNS = [
        'id', 'web_order_id', 'position', 'article_id', 'code', 'base_code', 'name', 'unit', 'qty', 'stock_per', 'vat_rate',
        'unit_excl_cents', 'unit_incl_cents', 'line_excl_cents', 'line_incl_cents',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'qty' => 'integer',
            'stock_per' => 'integer',
            'vat_rate' => 'integer',
            'unit_excl_cents' => 'integer',
            'unit_incl_cents' => 'integer',
            'line_excl_cents' => 'integer',
            'line_incl_cents' => 'integer',
        ];
    }
}
