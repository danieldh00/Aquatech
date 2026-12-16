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
 * @property string $shipment_id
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
 * @property CarbonImmutable|null $mail_sent_at
 * @property string $mail_sent_to
 * @property string|null $mail_sent_by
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

    /** Every status, in the order of the flow. */
    public const array STATUSES = [self::CONCEPT, self::SENT, self::INVOICED, self::CANCELLED];

    protected $table = 'shipment_transport_orders';

    /** @var list<string> */
    protected $fillable = [
        'shipment_id', 'supplier_id', 'number', 'status', 'service', 'amount_cents', 'invoiced_cents', 'pickup_location',
        'pickup_times', 'delivery_to', 'delivery_times', 'notes', 'mail_sent_at', 'mail_sent_to', 'mail_sent_by', 'created_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['amount_cents' => 'integer', 'invoiced_cents' => 'integer', 'mail_sent_at' => 'immutable_datetime'];
    }

    /** What the order costs: the real amount of the carrier's invoice when it is in, otherwise the price that was agreed. */
    public function costCents(): int
    {
        return $this->invoiced_cents ?? $this->amount_cents;
    }
}
