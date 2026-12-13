<?php

namespace App\Domains\Purchasing\Shipments;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * The link between a shipment and a purchase order: a container can carry several orders, and an order can be split
 * over several shipments (Melding: TAK-0033).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $shipment_id
 * @property string $order_id
 */
final class ShipmentOrder extends Model
{
    use BelongsToTenant, HasUuids;

    /** @var list<string> */
    protected $fillable = ['shipment_id', 'order_id'];
}
