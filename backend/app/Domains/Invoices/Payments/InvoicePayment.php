<?php

namespace App\Domains\Invoices\Payments;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One attempt of a customer to pay an invoice online (ADR 0053).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $invoice_id
 * @property string $provider_id
 * @property string $status
 * @property int $amount_cents
 * @property string|null $checkout_url
 * @property string|null $method
 * @property string|null $mode
 * @property CarbonImmutable|null $paid_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class InvoicePayment extends Model
{
    use BelongsToTenant, HasUuids;

    public const string OPEN = 'open';

    public const string PAID = 'betaald';

    public const string FAILED = 'mislukt';

    /** A staff member put the invoice back to open: a repeated webhook never makes it paid again. */
    public const string REVERTED = 'teruggezet';

    public const array COLUMNS = ['id', 'invoice_id', 'provider_id', 'status', 'amount_cents', 'checkout_url', 'method', 'mode', 'paid_at', 'created_at'];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['status' => self::OPEN];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount_cents' => 'integer',
            'paid_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
