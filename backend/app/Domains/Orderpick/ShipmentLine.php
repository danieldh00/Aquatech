<?php

namespace App\Domains\Orderpick;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * How many pieces of one order line went in a shipment (in the unit of the order line).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $shipment_id
 * @property string $web_order_line_id
 * @property int $qty
 */
final class ShipmentLine extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'web_order_shipment_lines';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['shipment_id', 'web_order_line_id', 'qty'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['qty' => 'integer'];
    }
}
