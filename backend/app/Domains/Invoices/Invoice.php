<?php

namespace App\Domains\Invoices;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * An invoice or credit note (ADR 0050). A draft can be changed and deleted; a final invoice has its number and never
 * changes again (bewaarplicht): it is corrected with a credit note.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string|null $number
 * @property string|null $number_prefix
 * @property int|null $number_year
 * @property int|null $number_sequence
 * @property string $status
 * @property string $kind
 * @property string|null $credit_of_id
 * @property string|null $customer_id
 * @property string|null $debtor_id
 * @property string|null $web_order_id
 * @property string|null $web_order_shipment_id
 * @property string|null $web_order_change_id
 * @property string|null $web_return_id
 * @property string|null $quote_id
 * @property string|null $work_order_id
 * @property string $source
 * @property CarbonImmutable $invoice_date
 * @property CarbonImmutable $due_date
 * @property int|null $payment_days
 * @property string $language
 * @property string|null $reference
 * @property array<string, string|null> $customer
 * @property string $customer_name
 * @property string|null $intro
 * @property string|null $notes
 * @property bool $prices_incl
 * @property bool $vat_reverse_charge
 * @property string $discount_type
 * @property int $discount_bp
 * @property int $discount_cents
 * @property string|null $discount_note
 * @property int $subtotal_cents
 * @property int $discount_total_cents
 * @property int $excl_cents
 * @property int $vat_cents
 * @property int $total_cents
 * @property array{vat?: list<array{rate: int, excl_cents: int, vat_cents: int}>, categories?: list<array{group: string, rate: int, excl_cents: int, vat_cents: int}>} $vat_breakdown
 * @property array{quote_number?: string, amount_cents?: int, instalment_id?: string}|null $deposit
 * @property bool $stock_booked
 * @property string|null $paid_via
 * @property CarbonImmutable|null $finalized_at
 * @property CarbonImmutable|null $paid_at
 * @property CarbonImmutable|null $credited_at
 * @property CarbonImmutable|null $exported_at
 * @property CarbonImmutable|null $sent_at
 * @property string|null $sent_to
 * @property string|null $send_error
 * @property CarbonImmutable|null $handed_over_at given to the customer on paper, so it counts as received without a mail
 * @property CarbonImmutable|null $no_reminder_until no payment reminder before this day; the days of the steps count from it
 * @property string|null $created_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $archived_at
 */
final class Invoice extends Model
{
    use BelongsToTenant, HasUuids;

    public const string DRAFT = 'concept';

    public const string FINAL = 'definitief';

    public const string PAID = 'betaald';

    /** Status with its Dutch label: "definitief" reads as "Openstaand" on screen. */
    public const array STATUSES = [self::DRAFT => 'Concept', self::FINAL => 'Openstaand', self::PAID => 'Betaald'];

    public const string INVOICE = 'factuur';

    public const string CREDIT = 'credit';

    public const array KINDS = [self::INVOICE => 'Factuur', self::CREDIT => 'Creditfactuur'];

    public const array SOURCES = ['handmatig', 'webshop', 'offerte', 'werkorder', 'meerwerk', 'import'];

    /** The columns every reader of an invoice needs; never SELECT *. */
    public const array COLUMNS = [
        'id', 'number', 'number_prefix', 'number_year', 'number_sequence', 'status', 'kind', 'credit_of_id', 'customer_id', 'debtor_id',
        'web_order_id', 'web_order_shipment_id', 'web_order_change_id', 'web_return_id', 'quote_id', 'work_order_id', 'source', 'invoice_date', 'due_date', 'payment_days', 'language', 'reference',
        'customer', 'customer_name', 'intro', 'notes', 'prices_incl', 'vat_reverse_charge', 'discount_type', 'discount_bp',
        'discount_cents', 'discount_note', 'subtotal_cents', 'discount_total_cents', 'excl_cents', 'vat_cents', 'total_cents',
        'vat_breakdown', 'deposit', 'stock_booked', 'paid_via', 'finalized_at', 'paid_at', 'credited_at', 'exported_at', 'sent_at',
        'sent_to', 'send_error', 'handed_over_at', 'no_reminder_until', 'created_by', 'created_at', 'updated_at',
    ];

    /** The columns of the invoice list. */
    public const array LIST_COLUMNS = [
        'id', 'number', 'status', 'kind', 'credit_of_id', 'customer_id', 'debtor_id', 'source', 'invoice_date', 'due_date', 'customer_name',
        'reference', 'excl_cents', 'vat_cents', 'total_cents', 'paid_at', 'credited_at', 'sent_at', 'exported_at', 'send_error', 'handed_over_at', 'created_at',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => self::DRAFT,
        'kind' => self::INVOICE,
        'source' => 'handmatig',
        'language' => 'nl',
        'discount_type' => 'pct',
        'discount_bp' => 0,
        'discount_cents' => 0,
        'prices_incl' => false,
        'vat_reverse_charge' => false,
        'stock_booked' => false,
    ];

    /**
     * Route model binding without SELECT *: only the known columns, within the organisation (global scope).
     *
     * @param  mixed  $value
     * @param  string|null  $field
     */
    public function resolveRouteBinding($value, $field = null): ?self
    {
        return is_string($value) ? self::query()->select(self::COLUMNS)->whereKey($value)->first() : null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'number_year' => 'integer',
            'number_sequence' => 'integer',
            'invoice_date' => 'immutable_date',
            'due_date' => 'immutable_date',
            'payment_days' => 'integer',
            'customer' => 'array',
            'prices_incl' => 'boolean',
            'vat_reverse_charge' => 'boolean',
            'discount_bp' => 'integer',
            'discount_cents' => 'integer',
            'subtotal_cents' => 'integer',
            'discount_total_cents' => 'integer',
            'excl_cents' => 'integer',
            'vat_cents' => 'integer',
            'total_cents' => 'integer',
            'vat_breakdown' => 'array',
            'deposit' => 'array',
            'stock_booked' => 'boolean',
            'finalized_at' => 'immutable_datetime',
            'paid_at' => 'immutable_datetime',
            'credited_at' => 'immutable_datetime',
            'exported_at' => 'immutable_datetime',
            'sent_at' => 'immutable_datetime',
            'handed_over_at' => 'immutable_datetime',
            'no_reminder_until' => 'immutable_date',
            'archived_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<InvoiceLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class)->select(InvoiceLine::COLUMNS)->orderBy('position');
    }

    /** The VAT rate a line is invoiced at: 0 with reverse charge. A line of a draft keeps its real rate (Melding: TAK-0435). */
    public function vatRateOf(InvoiceLine $line): int
    {
        return $this->vat_reverse_charge ? 0 : $line->vat_rate;
    }

    /**
     * Whether the customer has the invoice: mailed, handed over on paper, or taken over from the former bookkeeping.
     */
    public const string DELIVERED = "(invoices.sent_at IS NOT NULL OR invoices.handed_over_at IS NOT NULL OR invoices.source = 'import')";

    /**
     * Final invoices with an amount to pay that never reached the customer (Melding: TAK-0540): the filter "Nog niet
     * verstuurd" and the open task.
     *
     * @template TQuery of Builder<self>|QueryBuilder
     *
     * @param  TQuery  $query
     * @return TQuery
     */
    public static function undelivered(Builder|QueryBuilder $query): Builder|QueryBuilder
    {
        $query->where('status', self::FINAL)->where('kind', self::INVOICE)->whereNull('credited_at')->whereRaw(OpenAmount::SQL.' > 0')->whereRaw('NOT '.self::DELIVERED);

        return $query;
    }

    public function isDraft(): bool
    {
        return $this->status === self::DRAFT;
    }

    public function isCredit(): bool
    {
        return $this->kind === self::CREDIT;
    }
}
