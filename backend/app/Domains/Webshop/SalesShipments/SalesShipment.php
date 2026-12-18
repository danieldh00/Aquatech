<?php

namespace App\Domains\Webshop\SalesShipments;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * The delivery of a sales order by an external carrier or with own transport (Melding: TAK-0034). Courier parcels are
 * not here (they follow the courier link). Belongs to an order, or to a sales quote for a potential order.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string|null $web_order_id
 * @property string|null $quote_id
 * @property string $number
 * @property string $transport_mode
 * @property string $status
 * @property string $pickup_address
 * @property string $delivery_address
 * @property string $contact_name
 * @property string $contact_phone
 * @property string $delivery_times
 * @property bool $unload_tail_lift
 * @property bool $unload_crane
 * @property bool $unload_forklift
 * @property string $size_weight
 * @property CarbonImmutable|null $planned_on
 * @property string $window_from
 * @property string $window_to
 * @property string $tracking_url
 * @property bool $mail_planned
 * @property bool $mail_underway
 * @property bool $mail_rescheduled
 * @property bool $mail_delivered
 * @property CarbonImmutable|null $delivered_at
 * @property string $notes
 * @property string|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class SalesShipment extends Model
{
    use BelongsToTenant, HasUuids;

    public const string PLANNED = 'ingepland';

    public const string UNDERWAY = 'onderweg';

    public const string DELIVERED = 'afgeleverd';

    public const string CANCELLED = 'geannuleerd';

    public const array STATUSES = [self::PLANNED, self::UNDERWAY, self::DELIVERED, self::CANCELLED];

    /** External carrier (with a transport order) or own transport (status by hand, no tracking). */
    public const array MODES = ['transporteur', 'eigen'];

    /** The moments the customer can be mailed about. */
    public const array MOMENTS = ['ingepland', 'onderweg', 'datum_gewijzigd', 'afgeleverd'];

    /** @var list<string> */
    protected $fillable = [
        'web_order_id', 'quote_id', 'number', 'transport_mode', 'status', 'pickup_address', 'delivery_address', 'contact_name',
        'contact_phone', 'delivery_times', 'unload_tail_lift', 'unload_crane', 'unload_forklift', 'size_weight', 'planned_on',
        'window_from', 'window_to', 'tracking_url', 'mail_planned', 'mail_underway', 'mail_rescheduled', 'mail_delivered',
        'delivered_at', 'notes', 'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'planned_on' => 'date',
            'unload_tail_lift' => 'boolean', 'unload_crane' => 'boolean', 'unload_forklift' => 'boolean',
            'mail_planned' => 'boolean', 'mail_underway' => 'boolean', 'mail_rescheduled' => 'boolean', 'mail_delivered' => 'boolean',
            'delivered_at' => 'immutable_datetime',
        ];
    }
}
