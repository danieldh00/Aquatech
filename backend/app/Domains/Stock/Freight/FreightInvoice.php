<?php

namespace App\Domains\Stock\Freight;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A booked freight invoice (ADR 0120); its spread over the received layers is in FreightInvoiceLayer.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $invoice_number
 * @property string $carrier
 * @property CarbonImmutable $invoice_date
 * @property int $amount_cents
 * @property string $note
 * @property string|null $created_by
 * @property string $created_by_name
 * @property CarbonImmutable $created_at
 */
final class FreightInvoice extends Model
{
    use BelongsToTenant, HasUuids;

    public const null UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = ['invoice_number', 'carrier', 'invoice_date', 'amount_cents', 'note', 'created_by', 'created_by_name', 'created_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['invoice_date' => 'immutable_date', 'created_at' => 'immutable_datetime', 'amount_cents' => 'integer'];
    }
}
