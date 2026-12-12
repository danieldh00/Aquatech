<?php

namespace App\Domains\Purchasing;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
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
 * @property string $supplier_reference
 * @property string $notes
 * @property string|null $created_by
 * @property int|null $freight_cents
 * @property string $freight_note
 * @property CarbonImmutable|null $ordered_at
 * @property CarbonImmutable|null $closed_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class PurchaseOrder extends Model
{
    use BelongsToTenant, HasUuids;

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

    /** @var list<string> */
    protected $fillable = ['number', 'supplier_id', 'status', 'origin', 'expected_on', 'supplier_reference', 'notes', 'created_by', 'ordered_at', 'closed_at', 'freight_cents', 'freight_note'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expected_on' => 'immutable_date',
            'ordered_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'freight_cents' => 'integer',
        ];
    }

    /**
     * @return HasMany<PurchaseOrderLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseOrderLine::class, 'order_id')->orderBy('position')->orderBy('id');
    }
}
