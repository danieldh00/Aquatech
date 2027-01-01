<?php

namespace App\Domains\Purchasing\Parcels;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One parcel of a purchase order for a customer order (Melding: TAK-0649). `status` is what the carrier says, a
 * `manual_*` value is what somebody set by hand and wins. Link, number, carrier and detail are for staff only.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $order_id
 * @property string $source
 * @property string $url
 * @property string $number
 * @property string $carrier
 * @property CarbonImmutable|null $registered_at
 * @property string $status
 * @property string $detail
 * @property CarbonImmutable|null $status_at
 * @property CarbonImmutable|null $underway_at
 * @property CarbonImmutable|null $expected_on
 * @property string $expected_from
 * @property string $expected_to
 * @property string|null $manual_status
 * @property CarbonImmutable|null $manual_at when the status was set by hand
 * @property CarbonImmutable|null $manual_expected_on
 * @property CarbonImmutable|null $checked_at
 * @property string $error
 * @property string|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class Parcel extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'purchase_order_parcels';

    /** At most this many parcels per order. */
    public const int MAX_PER_ORDER = 20;

    public const string STAFF = 'intern';

    public const string SUPPLIER = 'leverancier';

    public const string ANNOUNCED = 'aangemeld';

    public const string UNDERWAY = 'onderweg';

    public const string OUT_FOR_DELIVERY = 'bezorging';

    public const string AT_PICKUP_POINT = 'afhaalpunt';

    public const string DELIVERED = 'bezorgd';

    public const string PROBLEM = 'probleem';

    public const string NOT_SENT = 'besteld';

    /** What can be set by hand. */
    public const array MANUAL = [self::NOT_SENT, self::UNDERWAY, self::DELIVERED];

    /** No number could be read from the link. */
    public const string NO_NUMBER = 'nummer';

    /** @var list<string> */
    protected $fillable = ['order_id', 'source', 'url', 'number', 'carrier', 'manual_status', 'manual_expected_on', 'error', 'created_by'];

    /** @var array<string, mixed> */
    protected $attributes = ['source' => self::STAFF, 'url' => '', 'number' => '', 'carrier' => '', 'status' => '', 'detail' => '', 'expected_from' => '', 'expected_to' => '', 'error' => ''];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'registered_at' => 'immutable_datetime', 'status_at' => 'immutable_datetime', 'manual_at' => 'immutable_datetime', 'underway_at' => 'immutable_datetime', 'checked_at' => 'immutable_datetime',
            'expected_on' => 'immutable_date', 'manual_expected_on' => 'immutable_date', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        self::saving(static function (Parcel $parcel): void {
            if ($parcel->isDirty('manual_status')) {
                $parcel->manual_at = $parcel->manual_status === null ? null : CarbonImmutable::now();
            }
        });
    }

    /** Arrived at the address of the purchase order; that is not always the customer. */
    public function arrived(): bool
    {
        return ($this->manual_status ?? $this->status) === self::DELIVERED;
    }

    /** When it arrived: what was set by hand counts from that moment. */
    public function arrivedAt(): ?CarbonImmutable
    {
        return ! $this->arrived() ? null : ($this->manual_status === null ? $this->status_at : $this->manual_at);
    }

    /** Really on its way: a parcel that is only announced is not. */
    public function underway(): bool
    {
        return $this->manual_status === null ? $this->underway_at !== null : $this->manual_status !== self::NOT_SENT;
    }

    public function problem(): bool
    {
        return $this->manual_status === null && $this->status === self::PROBLEM;
    }

    /**
     * @return array<string, mixed> for staff only
     */
    public function view(): array
    {
        return [
            'id' => $this->id, 'source' => $this->source, 'url' => $this->url, 'number' => $this->number, 'carrier' => $this->carrier, 'carrier_name' => Carriers::name($this->carrier),
            'followed' => $this->registered_at !== null, 'status' => $this->status, 'detail' => $this->detail, 'status_at' => $this->status_at?->toIso8601String(),
            'expected_on' => $this->expected_on?->toDateString(), 'manual_status' => $this->manual_status, 'manual_expected_on' => $this->manual_expected_on?->toDateString(),
            'checked_at' => $this->checked_at?->toIso8601String(), 'error' => $this->error, 'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
