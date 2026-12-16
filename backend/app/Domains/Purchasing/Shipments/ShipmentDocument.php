<?php

namespace App\Domains\Purchasing\Shipments;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A PDF kept with a shipment (Melding: TAK-0088). `data` holds the encrypted PDF: select it only when the file itself
 * is needed. `with_transport_order` marks the files that go with the transport order mail.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $shipment_id
 * @property string $name
 * @property int $size
 * @property string $content_hash
 * @property string $data
 * @property bool $with_transport_order
 * @property string|null $created_by
 * @property CarbonImmutable|null $created_at
 */
final class ShipmentDocument extends Model
{
    use BelongsToTenant, HasUuids;

    /** The columns without the PDF itself. */
    public const array COLUMNS = ['id', 'shipment_id', 'name', 'size', 'with_transport_order', 'created_at'];

    /** @var list<string> */
    protected $fillable = ['shipment_id', 'name', 'size', 'content_hash', 'data', 'with_transport_order', 'created_by'];

    /**
     * Route binding without the encrypted PDF, so a toggle or delete never loads the file; `show` fetches `data` itself.
     *
     * @param  mixed  $value
     * @param  string|null  $field
     */
    public function resolveRouteBinding($value, $field = null): ?Model
    {
        return $this->newQuery()->select(self::COLUMNS)->where($field ?? $this->getRouteKeyName(), $value)->first();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['size' => 'integer', 'with_transport_order' => 'boolean', 'created_at' => 'immutable_datetime'];
    }
}
