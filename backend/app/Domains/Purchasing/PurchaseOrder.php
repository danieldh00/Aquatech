<?php

namespace App\Domains\Purchasing;

use App\Domains\Purchasing\Parcels\Parcel;
use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A purchase order at one supplier (ADR 0035). Only a concept can be changed or thrown away; an ordered order is
 * received (possibly in parts), closed or cancelled.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $number
 * @property string $supplier_id
 * @property string $status
 * @property string $origin
 * @property CarbonImmutable|null $expected_on
 * @property CarbonImmutable|null $confirmed_on
 * @property CarbonImmutable|null $ready_on
 * @property CarbonImmutable|null $shipped_on
 * @property string|null $milestone
 * @property string $supplier_reference
 * @property string $notes
 * @property string|null $created_by
 * @property int|null $freight_cents
 * @property string $freight_note
 * @property string|null $web_order_id
 * @property string $delivery_kind
 * @property array{name: string, street: string, postcode: string, city: string, country: string, contact?: string}|null $delivery_to
 * @property string|null $delivery_location_id
 * @property string $tracking_code
 * @property CarbonImmutable|null $tracking_at
 * @property CarbonImmutable|null $tracking_mailed_at
 * @property string $tracking_mailed_code
 * @property string|null $supplier_link_hash
 * @property string|null $supplier_link_sealed
 * @property CarbonImmutable|null $supplier_link_expires_at
 * @property CarbonImmutable|null $mail_sent_at
 * @property string $mail_sent_to
 * @property string|null $mail_sent_by
 * @property string|null $mail_error
 * @property CarbonImmutable|null $ordered_at
 * @property CarbonImmutable|null $closed_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class PurchaseOrder extends Model
{
    use BelongsToTenant, HasUuids;

    /**
     * Orders whose goods reach our warehouse: not a supplier delivery straight to the customer or another address
     * (Melding: TAK-0022), whose goods never enter our stock.
     *
     * @param  Builder<PurchaseOrder>  $query
     */
    public function scopeAtWarehouse(Builder $query): void
    {
        $query->where(fn (Builder $match) => $match->whereNull('web_order_id')->orWhere('delivery_kind', self::TO_WAREHOUSE));
    }

    public const string CONCEPT = 'concept';

    public const string ORDERED = 'besteld';

    public const string PARTLY_RECEIVED = 'deels_ontvangen';

    public const string RECEIVED = 'ontvangen';

    public const string CANCELLED = 'geannuleerd';

    /** Every status, in the order of the flow. */
    public const array STATUSES = [self::CONCEPT, self::ORDERED, self::PARTLY_RECEIVED, self::RECEIVED, self::CANCELLED];

    /** Orders whose goods are still to come. */
    public const array OPEN_STATUSES = [self::CONCEPT, self::ORDERED, self::PARTLY_RECEIVED];

    public const string MANUAL = 'handmatig';

    public const string PROPOSAL = 'voorstel';

    public const string RECEIPT = 'ontvangst';

    /** Prepared for a customer order whose articles the supplier delivers (Melding: TAK-0022). */
    public const string CUSTOMER_ORDER = 'klantorder';

    /** Delivery to the customer of the web order. */
    public const string TO_CUSTOMER = 'klant';

    /** Delivery to one of our own locations (Melding: TAK-0651); without locations the address of the company profile. */
    public const string TO_WAREHOUSE = 'magazijn';

    /** Delivery to another address, for example a forwarder. */
    public const string TO_OTHER = 'anders';

    public const array DELIVERY_KINDS = [self::TO_CUSTOMER, self::TO_WAREHOUSE, self::TO_OTHER];

    /** @var list<string> */
    protected $fillable = ['number', 'supplier_id', 'status', 'origin', 'expected_on', 'supplier_reference', 'notes', 'created_by', 'ordered_at', 'closed_at', 'freight_cents', 'freight_note',
        'web_order_id', 'delivery_kind', 'delivery_to', 'delivery_location_id', 'tracking_code', 'tracking_at', 'tracking_mailed_at', 'tracking_mailed_code', 'mail_sent_at', 'mail_sent_to', 'mail_sent_by', 'mail_error'];

    /**
     * The defaults of the columns, so a new order answers the same as one read back (null is no text; Melding: TAK-0380).
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => self::CONCEPT, 'origin' => self::MANUAL, 'supplier_reference' => '', 'notes' => '', 'freight_note' => '',
        'delivery_kind' => '', 'tracking_code' => '', 'tracking_mailed_code' => '', 'mail_sent_to' => '',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expected_on' => 'immutable_date',
            'confirmed_on' => 'immutable_date',
            'ready_on' => 'immutable_date',
            'shipped_on' => 'immutable_date',
            'ordered_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'freight_cents' => 'integer',
            'delivery_to' => 'array',
            'tracking_at' => 'immutable_datetime',
            'tracking_mailed_at' => 'immutable_datetime',
            'mail_sent_at' => 'immutable_datetime',
            'supplier_link_expires_at' => 'immutable_datetime',
        ];
    }

    /** False for a supplier delivery straight to the customer or another address (see `scopeAtWarehouse`). */
    public function toWarehouse(): bool
    {
        return $this->web_order_id === null || $this->delivery_kind === self::TO_WAREHOUSE;
    }

    /**
     * The parcels of a customer order (Melding: TAK-0649), for staff only.
     *
     * @return HasMany<Parcel, $this>
     */
    public function parcels(): HasMany
    {
        return $this->hasMany(Parcel::class, 'order_id')->orderBy('created_at')->orderBy('id');
    }

    /**
     * @return HasMany<PurchaseOrderLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseOrderLine::class, 'order_id')->orderBy('position')->orderBy('id');
    }
}
