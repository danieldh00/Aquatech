<?php

namespace App\Domains\Purchasing\Shipments;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * The physical transport of one or more purchase orders (Melding: TAK-0033, ADR 0145).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $number
 * @property string $status
 * @property string $transport_type
 * @property string $container_number
 * @property string $bill_of_lading
 * @property string $shipping_line
 * @property string $vessel
 * @property string $vessel_imo
 * @property string $load_port
 * @property string $discharge_port
 * @property string $tracking_url
 * @property string $product_type
 * @property int|null $expected_weight_kg
 * @property CarbonImmutable|null $production_start_on
 * @property int|null $production_days
 * @property CarbonImmutable|null $ready_on
 * @property CarbonImmutable|null $departure_on
 * @property int|null $transit_days
 * @property CarbonImmutable|null $eta_on
 * @property CarbonImmutable|null $arrival_on
 * @property int $handling_days
 * @property int|null $free_time_days
 * @property string $notes
 * @property CarbonImmutable|null $ais_eta_on
 * @property CarbonImmutable|null $ais_seen_at
 * @property CarbonImmutable|null $freight_applied_at
 * @property string|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class Shipment extends Model
{
    use BelongsToTenant, HasUuids;

    public const string PLANNED = 'gepland';

    public const string UNDERWAY = 'onderweg';

    public const string ARRIVED = 'aangekomen';

    public const string RECEIVED = 'ontvangen';

    public const string CANCELLED = 'geannuleerd';

    /** Every status, in the order of the flow. */
    public const array STATUSES = [self::PLANNED, self::UNDERWAY, self::ARRIVED, self::RECEIVED, self::CANCELLED];

    /** Shipments that are still on their way to the warehouse. */
    public const array OPEN_STATUSES = [self::PLANNED, self::UNDERWAY, self::ARRIVED];

    /** Every kind of transport. */
    public const array TRANSPORT_TYPES = ['container_20ft', 'container_40ft', 'container_45ft', 'megatrailer', 'vrachtwagen', 'anders'];

    /** @var list<string> */
    protected $fillable = [
        'number', 'status', 'transport_type', 'container_number', 'bill_of_lading', 'shipping_line', 'vessel', 'vessel_imo',
        'load_port', 'discharge_port', 'tracking_url', 'product_type', 'expected_weight_kg', 'production_start_on',
        'production_days', 'ready_on', 'departure_on', 'transit_days', 'eta_on', 'arrival_on', 'handling_days',
        'free_time_days', 'notes', 'created_by', 'ais_eta_on', 'ais_seen_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expected_weight_kg' => 'integer',
            'production_start_on' => 'date',
            'production_days' => 'integer',
            'ready_on' => 'date',
            'departure_on' => 'date',
            'transit_days' => 'integer',
            'eta_on' => 'date',
            'arrival_on' => 'date',
            'handling_days' => 'integer',
            'free_time_days' => 'integer',
            'ais_eta_on' => 'date',
            'ais_seen_at' => 'immutable_datetime',
            'freight_applied_at' => 'immutable_datetime',
        ];
    }
}
