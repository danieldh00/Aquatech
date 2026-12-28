<?php

namespace App\Domains\Quotes;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A quote (ADR 0070). Concept and sent quotes can be changed; after an acceptance (status `akkoord` with evidence in
 * `acceptance`) the quote is locked. A deleted quote keeps its row (`deleted_at`), so its number never comes back.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $number
 * @property string $status
 * @property string $title
 * @property string $kind `handel` (articles only) or `installatie` (ADR 0172)
 * @property array<string, mixed>|null $installation what only an Installatie quote has: rate, travel, crew, unplaced parts, result
 * @property string|null $owner_id
 * @property string|null $customer_id
 * @property array<string, string|null> $customer
 * @property string $customer_name
 * @property bool $delivery_same
 * @property string|null $delivery_address
 * @property CarbonImmutable $quote_date
 * @property CarbonImmutable $valid_until
 * @property string|null $reference
 * @property string|null $intro
 * @property string|null $terms
 * @property string|null $internal_note
 * @property string|null $source `webshop` for a quote request from the webshop, null for a quote an employee made
 * @property string $discount_type
 * @property int $discount_bp
 * @property int $discount_cents
 * @property string|null $discount_note
 * @property int|null $payment_days
 * @property string $language
 * @property bool $vat_reverse_charge
 * @property string $layout
 * @property bool $deposit_on
 * @property string $deposit_type
 * @property int $deposit_bp
 * @property int $deposit_cents
 * @property string|null $payment_schedule
 * @property string|null $payment_method
 * @property string|null $plan_id
 * @property string|null $plan_title
 * @property int $subtotal_cents
 * @property int $discount_total_cents
 * @property int $excl_cents
 * @property int $vat_cents
 * @property int $total_cents
 * @property array{vat?: list<array{rate: int, excl_cents: int, vat_cents: int}>, sections?: list<array{section: string, amount_cents: int}>} $vat_breakdown
 * @property string|null $share_hash
 * @property string|null $share_token_sealed
 * @property CarbonImmutable|null $shared_at
 * @property CarbonImmutable|null $viewed_at
 * @property CarbonImmutable|null $last_viewed_at
 * @property int $view_count
 * @property CarbonImmutable|null $sent_at
 * @property string|null $sent_to
 * @property string|null $send_error
 * @property int $followup_count
 * @property CarbonImmutable|null $followup_at
 * @property bool $followup_off no reminder for this quote, whatever the settings say
 * @property CarbonImmutable|null $renewal_requested_at when the customer asked for a new quote on the expired page
 * @property CarbonImmutable|null $responded_at
 * @property array<string, mixed>|null $acceptance
 * @property CarbonImmutable|null $archived_at
 * @property CarbonImmutable|null $deleted_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class Quote extends Model
{
    use BelongsToTenant, HasUuids;

    public const string DRAFT = 'concept';

    public const string SENT = 'verzonden';

    public const string ACCEPTED = 'akkoord';

    public const string REJECTED = 'afgewezen';

    public const array STATUSES = [self::DRAFT => 'Concept', self::SENT => 'Verzonden', self::ACCEPTED => 'Akkoord', self::REJECTED => 'Afgewezen'];

    public const string SOURCE_WEBSHOP = 'webshop';

    public const string TRADE = 'handel';

    public const string INSTALLATION = 'installatie';

    public const array KINDS = [self::TRADE => 'Handel', self::INSTALLATION => 'Installatie'];

    /** The code of the shipping costs, the only line without an article on a Handel quote. */
    public const string SHIPPING_CODE = 'VERZENDKOSTEN';

    public const array SECTIONS = ['materiaal' => 'Materialen', 'arbeid' => 'Arbeid', 'post' => 'Installatieposten', 'overig' => 'Overig'];

    /** The columns every reader of a quote needs; never SELECT *. */
    public const array COLUMNS = [
        'id', 'number', 'status', 'kind', 'installation', 'title', 'owner_id', 'customer_id', 'customer', 'customer_name', 'delivery_same', 'delivery_address',
        'quote_date', 'valid_until', 'reference', 'intro', 'terms', 'internal_note', 'source', 'discount_type', 'discount_bp', 'discount_cents',
        'discount_note', 'payment_days', 'language', 'vat_reverse_charge', 'layout', 'deposit_on', 'deposit_type', 'deposit_bp',
        'deposit_cents', 'payment_schedule', 'payment_method', 'plan_id', 'plan_title', 'subtotal_cents', 'discount_total_cents', 'excl_cents', 'vat_cents', 'total_cents',
        'vat_breakdown', 'share_hash', 'share_token_sealed', 'shared_at', 'viewed_at', 'last_viewed_at', 'view_count', 'sent_at',
        'sent_to', 'send_error', 'followup_count', 'followup_at', 'followup_off', 'renewal_requested_at', 'responded_at', 'acceptance', 'archived_at', 'deleted_at', 'created_at', 'updated_at',
    ];

    /** The columns of the list. */
    public const array LIST_COLUMNS = [
        'id', 'number', 'status', 'kind', 'title', 'owner_id', 'customer_id', 'customer_name', 'source', 'quote_date', 'valid_until', 'excl_cents',
        'total_cents', 'sent_at', 'viewed_at', 'responded_at', 'archived_at', 'deleted_at', 'created_at', 'updated_at',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => self::DRAFT,
        'kind' => self::TRADE,
        'language' => 'nl',
        'layout' => 'specificatie',
        'discount_type' => 'pct',
        'discount_bp' => 0,
        'discount_cents' => 0,
        'deposit_on' => false,
        'deposit_type' => 'pct',
        'deposit_bp' => 3000,
        'deposit_cents' => 0,
        'delivery_same' => true,
        'vat_reverse_charge' => false,
        'view_count' => 0,
        'followup_off' => false,
    ];

    /**
     * Route model binding without SELECT *: only the known columns, within the organisation, never a deleted quote.
     *
     * @param  mixed  $value
     * @param  string|null  $field
     */
    public function resolveRouteBinding($value, $field = null): ?self
    {
        return is_string($value) ? self::query()->select(self::COLUMNS)->whereKey($value)->whereNull('deleted_at')->first() : null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'customer' => 'array',
            'installation' => 'array',
            'delivery_same' => 'boolean',
            'quote_date' => 'immutable_date',
            'valid_until' => 'immutable_date',
            'discount_bp' => 'integer',
            'discount_cents' => 'integer',
            'payment_days' => 'integer',
            'vat_reverse_charge' => 'boolean',
            'deposit_on' => 'boolean',
            'deposit_bp' => 'integer',
            'deposit_cents' => 'integer',
            'subtotal_cents' => 'integer',
            'discount_total_cents' => 'integer',
            'excl_cents' => 'integer',
            'vat_cents' => 'integer',
            'total_cents' => 'integer',
            'vat_breakdown' => 'array',
            'shared_at' => 'immutable_datetime',
            'viewed_at' => 'immutable_datetime',
            'last_viewed_at' => 'immutable_datetime',
            'view_count' => 'integer',
            'sent_at' => 'immutable_datetime',
            'followup_count' => 'integer',
            'followup_at' => 'immutable_datetime',
            'followup_off' => 'boolean',
            'renewal_requested_at' => 'immutable_datetime',
            'responded_at' => 'immutable_datetime',
            'acceptance' => 'array',
            'archived_at' => 'immutable_datetime',
            'deleted_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<QuoteLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(QuoteLine::class)->select(QuoteLine::COLUMNS)->orderBy('position');
    }

    /**
     * Quotes that are not deleted.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeAlive(Builder $query): Builder
    {
        return $query->whereNull('deleted_at');
    }

    /** The VAT rate a line is sold at: 0 with reverse charge. The line itself keeps its real rate. */
    public function vatRateOf(QuoteLine $line): int
    {
        return $this->vat_reverse_charge ? 0 : $line->vat_rate;
    }

    /** Whether the customer sees the price of a line: with the layout "totaal" only that of an option. */
    public function showsPriceOf(QuoteLine $line): bool
    {
        return $this->layout !== 'totaal' || $line->optional;
    }

    public function isLocked(): bool
    {
        return $this->status === self::ACCEPTED && $this->acceptance !== null;
    }

    public function isExpired(): bool
    {
        // The last valid day ends at midnight in the Netherlands, not in UTC (TAK-0192, F-07).
        return $this->valid_until->toDateString() < CarbonImmutable::now('Europe/Amsterdam')->toDateString();
    }

    /** Whether the customer can ask for a new quote: sent, never answered and expired (Melding: TAK-0541). */
    public function canRequestRenewal(): bool
    {
        return $this->status === self::SENT && $this->acceptance === null && $this->isExpired();
    }

    /** Whether the customer asked for a new quote since it expired; a longer validity settles an older request. */
    public function renewalRequested(): bool
    {
        return $this->renewal_requested_at !== null && $this->canRequestRenewal()
            && $this->renewal_requested_at->setTimezone('Europe/Amsterdam')->toDateString() > $this->valid_until->toDateString();
    }
}
