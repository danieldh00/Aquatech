<?php

namespace App\Domains\Webshop\SalesShipments;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A customer mail that was sent about a sales shipment (Melding: TAK-0034). Unique per moment and planned date, so the
 * same message never goes twice.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $sales_shipment_id
 * @property string $moment
 * @property string $sent_to
 * @property string $planned_key
 * @property CarbonImmutable|null $created_at
 */
final class SalesShipmentMailLog extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'sales_shipment_mails';

    /** @var list<string> */
    protected $fillable = ['sales_shipment_id', 'moment', 'sent_to', 'planned_key'];
}
