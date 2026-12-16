<?php

namespace App\Domains\Orderpick;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One shipment of a webshop order (ADR 0055). `label_pdf` is the label of the carrier, encrypted with the app key.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $web_order_id
 * @property int $number
 * @property string|null $shipped_by
 * @property string $shipped_by_name
 * @property string $carrier
 * @property string|null $tracking_code
 * @property string|null $label_pdf
 * @property CarbonImmutable|null $label_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class Shipment extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'web_order_shipments';

    /** Never the label itself in a list. */
    public const array COLUMNS = ['id', 'web_order_id', 'number', 'shipped_by_name', 'carrier', 'tracking_code', 'label_at', 'created_at'];

    /** @var list<string> */
    protected $fillable = ['web_order_id', 'number', 'shipped_by', 'shipped_by_name', 'carrier', 'client_id', 'tracking_code'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['number' => 'integer', 'label_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }

    /**
     * @return HasMany<ShipmentLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(ShipmentLine::class);
    }
}
