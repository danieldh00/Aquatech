<?php

namespace App\Domains\Purchasing\Shipments\Transport;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * An order to a carrier for one leg of a shipment (Melding: TAK-0088).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string|null $shipment_id
 * @property string|null $sales_shipment_id
 * @property string $kind
 * @property string $supplier_id
 * @property string $number
 * @property string $status
 * @property string $service
 * @property int $amount_cents
 * @property int|null $invoiced_cents
 * @property string $pickup_location
 * @property string $pickup_times
 * @property string $delivery_to
 * @property string $delivery_times
 * @property string $notes
 * @property list<array<string, mixed>> $units
 * @property string $carrier_reference
 * @property string $carrier_service
 * @property CarbonImmutable|null $carrier_pickup_on
 * @property string $carrier_pickup_from
 * @property string $carrier_pickup_to
 * @property CarbonImmutable|null $carrier_registered_at
 * @property string $carrier_status
 * @property string $carrier_status_text
 * @property CarbonImmutable|null $carrier_status_at
 * @property CarbonImmutable|null $carrier_checked_at
 * @property string|null $carrier_label
 * @property CarbonImmutable|null $mail_sent_at
 * @property string $mail_sent_to
 * @property string|null $mail_sent_by
 * @property string|null $mail_error
 * @property string|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class TransportOrder extends Model
{
    use BelongsToTenant, HasUuids;

    public const string CONCEPT = 'concept';

    public const string SENT = 'verstuurd';

    public const string INVOICED = 'gefactureerd';

    public const string CANCELLED = 'geannuleerd';

    /** GO! takes a cancellation until this many hours before the pickup window opens. */
    public const int CARRIER_CANCEL_HOURS = 2;

    /** Price request (TAK-0034): asked from the carrier, price entered, or closed because another carrier was chosen. */
    public const string QUOTE_ASKED = 'prijsaanvraag';

    public const string QUOTE_RECEIVED = 'offerte_ontvangen';

    public const string QUOTE_NOT_CHOSEN = 'niet_gekozen';

    public const string KIND_ORDER = 'opdracht';

    public const string KIND_QUOTE = 'prijsaanvraag';

    /** Every status, in the order of the flow. */
    public const array STATUSES = [self::CONCEPT, self::SENT, self::INVOICED, self::CANCELLED, self::QUOTE_ASKED, self::QUOTE_RECEIVED, self::QUOTE_NOT_CHOSEN];

    protected $table = 'shipment_transport_orders';

    /** @var list<string> */
    protected $fillable = [
        'shipment_id', 'sales_shipment_id', 'kind', 'supplier_id', 'number', 'status', 'service', 'amount_cents', 'invoiced_cents', 'pickup_location',
        'pickup_times', 'delivery_to', 'delivery_times', 'notes', 'mail_sent_at', 'mail_sent_to', 'mail_sent_by', 'mail_error', 'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['amount_cents' => 'integer', 'invoiced_cents' => 'integer', 'mail_sent_at' => 'immutable_datetime', 'units' => 'array', 'carrier_pickup_on' => 'immutable_date', 'carrier_registered_at' => 'immutable_datetime', 'carrier_status_at' => 'immutable_datetime', 'carrier_checked_at' => 'immutable_datetime'];
    }

    /** A price request that was not answered with a chosen carrier does not count as a cost; an answered one counts as expected freight. */
    public function countsAsCost(): bool
    {
        return ! in_array($this->status, [self::CANCELLED, self::QUOTE_NOT_CHOSEN], true) && ($this->kind === self::KIND_ORDER || $this->status === self::QUOTE_RECEIVED);
    }

    /** What the order costs: the real amount of the carrier's invoice when it is in, otherwise the price that was agreed. */
    public function costCents(): int
    {
        return $this->invoiced_cents ?? $this->amount_cents;
    }

    /** Whether the carrier (GO!) has this order booked and did not report it cancelled. */
    public function bookedAtCarrier(): bool
    {
        return $this->carrier_reference !== '' && $this->carrier_status !== 'geannuleerd';
    }

    /** Whether GO! still takes a cancellation: booked, and the pickup window opens more than two hours from now. */
    public function cancellableAtCarrier(): bool
    {
        if (! $this->bookedAtCarrier() || $this->status === self::CANCELLED || $this->carrier_pickup_on === null) {
            return false;
        }
        $from = preg_match('/^\d{2}:\d{2}$/', $this->carrier_pickup_from) === 1 ? $this->carrier_pickup_from : '00:00';
        $opens = CarbonImmutable::parse($this->carrier_pickup_on->toDateString().' '.$from, 'Europe/Amsterdam');

        return CarbonImmutable::now('Europe/Amsterdam')->addHours(self::CARRIER_CANCEL_HOURS)->lessThan($opens);
    }
}
