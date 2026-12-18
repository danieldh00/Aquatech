<?php

namespace App\Domains\Purchasing\Shipments;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One leg of the journey of a shipment with its own vessel (Melding: TAK-0088).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $shipment_id
 * @property int $position
 * @property string $load_port
 * @property string $discharge_port
 * @property string $vessel
 * @property string $vessel_imo
 * @property CarbonImmutable|null $departure_on
 * @property CarbonImmutable|null $arrival_on
 * @property string|null $mmsi
 * @property CarbonImmutable|null $ais_eta_at
 * @property string $ais_destination
 * @property CarbonImmutable|null $ais_seen_at
 */
final class ShipmentLeg extends Model
{
    use BelongsToTenant, HasUuids;

    /** @var list<string> */
    protected $fillable = ['shipment_id', 'position', 'load_port', 'discharge_port', 'vessel', 'vessel_imo', 'departure_on', 'arrival_on', 'mmsi', 'ais_eta_at', 'ais_destination', 'ais_seen_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['position' => 'integer', 'departure_on' => 'date', 'arrival_on' => 'date', 'ais_eta_at' => 'immutable_datetime', 'ais_seen_at' => 'immutable_datetime'];
    }
}
