<?php

namespace App\Domains\Webshop\Returns;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One order line in a return: what the customer asked back and what staff approved (ADR 0057).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $web_return_id
 * @property string $web_order_line_id
 * @property int $requested_qty
 * @property int $qty
 */
final class WebReturnLine extends Model
{
    use BelongsToTenant, HasUuids;

    public $timestamps = false;

    public const array COLUMNS = ['id', 'web_return_id', 'web_order_line_id', 'requested_qty', 'qty'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['requested_qty' => 'integer', 'qty' => 'integer'];
    }
}
