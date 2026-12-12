<?php

namespace App\Domains\Invoices\Visma;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * An invoice on its way to Visma (ADR 0051): the id and number Visma gave it, or the last error.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $invoice_id
 * @property string|null $visma_invoice_id
 * @property string|null $visma_number
 * @property CarbonImmutable|null $synced_at
 * @property string|null $error
 */
final class VismaInvoice extends Model
{
    use BelongsToTenant, HasUuids;

    public const array COLUMNS = ['id', 'invoice_id', 'visma_invoice_id', 'visma_number', 'synced_at', 'error'];

    /** @var list<string> */
    protected $fillable = ['invoice_id', 'visma_invoice_id', 'visma_number', 'synced_at', 'error'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['synced_at' => 'immutable_datetime'];
    }
}
