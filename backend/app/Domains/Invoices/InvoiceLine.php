<?php

namespace App\Domains\Invoices;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One line of an invoice: quantity in hundredths, price per unit and amount in cents (ADR 0050).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $invoice_id
 * @property int $position
 * @property string|null $article_id
 * @property string|null $code
 * @property string $description
 * @property int $quantity_hundredths
 * @property string|null $unit
 * @property int $unit_price_cents
 * @property int $amount_cents
 * @property int $vat_rate
 * @property string $revenue_group
 * @property bool $is_deposit
 */
final class InvoiceLine extends Model
{
    use BelongsToTenant, HasUuids;

    public $timestamps = false;

    public const array COLUMNS = [
        'id', 'invoice_id', 'position', 'article_id', 'code', 'description', 'quantity_hundredths', 'unit', 'unit_price_cents',
        'amount_cents', 'vat_rate', 'revenue_group', 'is_deposit',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'quantity_hundredths' => 'integer',
            'unit_price_cents' => 'integer',
            'amount_cents' => 'integer',
            'vat_rate' => 'integer',
            'is_deposit' => 'boolean',
        ];
    }

    /** A line that only heads the lines below it (Meerwerk): no quantity and no price. */
    public function isHeading(): bool
    {
        return $this->quantity_hundredths === 0 && $this->unit_price_cents === 0;
    }
}
