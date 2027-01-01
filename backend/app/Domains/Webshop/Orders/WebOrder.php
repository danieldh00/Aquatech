<?php

namespace App\Domains\Webshop\Orders;

use App\Domains\WorkOrders\WorkOrder;
use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * A webshop order (ADR 0046). Placed by the shop through the webshop API; prices, VAT and totals are computed here.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $number
 * @property string|null $customer_id
 * @property string $customer_group
 * @property bool $wholesale
 * @property string $status
 * @property string $payment_method
 * @property string|null $pay_status
 * @property string $name
 * @property string $email
 * @property string|null $phone
 * @property array<string, string> $address
 * @property array<string, string>|null $billing_address
 * @property string $shipping_method
 * @property int $shipping_excl_cents
 * @property int $shipping_vat_cents
 * @property bool $prices_excl
 * @property int $excl_cents
 * @property int $vat_cents
 * @property int $total_incl_cents
 * @property string|null $note
 * @property string|null $guest_token_hash
 * @property string|null $guest_token_sealed
 * @property string|null $idempotency_request_hash
 * @property bool $vat_shifted
 * @property string|null $vat_number
 * @property array{status: string, checked_at: string, request_id: string|null, name: string|null}|null $vat_check
 * @property bool $dropshipping
 * @property string|null $dropship_proof_email
 * @property bool $allow_partial
 * @property bool $bank_transfer the customer chose in the shop to pay up front by bank transfer
 * @property CarbonImmutable|null $packing_slip_printed_at
 * @property CarbonImmutable|null $picking_started_at
 * @property string|null $picking_started_by
 * @property CarbonImmutable|null $picked_at
 * @property string|null $quote_id
 * @property string $source
 * @property string|null $customer_reference
 * @property string|null $contact_person
 * @property string|null $desired_on
 * @property string|null $internal_note
 * @property string|null $source_message
 * @property CarbonImmutable|null $payment_reminder_sent_at
 * @property CarbonImmutable|null $stock_hold_until
 * @property array{text: string, min: int|null, max: int|null, day_type: string|null}|null $eta
 * @property CarbonImmutable|null $reserved_until
 * @property CarbonImmutable|null $reservation_released_at
 * @property CarbonImmutable|null $paid_at
 * @property string|null $payment_registered_by the employee who registered a bank payment
 * @property bool $ordered_as_business a private account ordered as a business, without cooling-off period
 * @property CarbonImmutable|null $terms_accepted_at
 * @property string|null $terms_version_id
 * @property CarbonImmutable|null $cancelled_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property array<int, int>|null $deposit_deduction the quote deposit that comes off this prepaid order: cents incl. VAT per VAT rate
 * @property CarbonImmutable|null $archived_at
 * @property string|null $mail_error why the last confirmation mail never left
 */
final class WebOrder extends Model
{
    use BelongsToTenant, HasUuids;

    public const string NEW = 'nieuw';

    /** Its material went to a work order (ADR 0170): that one reserves, books and invoices. */
    public const string WORK_ORDER = 'werkorder';

    public const string SHIPPED = 'verzonden';

    public const string CANCELLED = 'geannuleerd';

    public const array STATUSES = [self::NEW, self::WORK_ORDER, self::SHIPPED, self::CANCELLED];

    /** The status as the office reads it; the customer sees other words (OrderPageModel). */
    public const array STATUS_LABELS = [self::NEW => 'Nieuw', self::WORK_ORDER => 'Via werkorder', self::SHIPPED => 'Verzonden', self::CANCELLED => 'Geannuleerd'];

    public const string SOURCE_SHOP = 'webshop';

    public const string SOURCE_QUOTE = 'offerte';

    /** Where an order came from: the shop, a channel entered by hand, or an accepted quote. */
    public const array SOURCES = [self::SOURCE_SHOP, 'whatsapp', 'telefoon', 'email', 'balie', self::SOURCE_QUOTE];

    public const string ONLINE = 'online';

    public const string ON_ACCOUNT = 'rekening';

    public const array PAYMENT_METHODS = [self::ONLINE, self::ON_ACCOUNT];

    public const string PAY_OPEN = 'open';

    public const string PAY_PAID = 'betaald';

    public const string PAY_FAILED = 'mislukt';

    public const string PAY_EXPIRED = 'verlopen';

    /** Delivery methods the shop offers (hub/backend/src/webshop/shipping.js); pickup is never preselected or promoted. */
    public const array SHIPPING_METHODS = ['dpd', 'pallet', 'eigen', 'ophalen'];

    /** Shipping is always charged at the standard VAT rate. */
    public const int SHIPPING_VAT_RATE = 21;

    /** How long the link without signing in works, from the day of the order. */
    public const int GUEST_LINK_YEARS = 2;

    /** The columns every reader of an order needs; never SELECT *. */
    public const array COLUMNS = [
        'id', 'number', 'customer_id', 'customer_group', 'wholesale', 'status', 'payment_method', 'pay_status', 'name', 'email',
        'phone', 'address', 'billing_address', 'shipping_method', 'shipping_excl_cents', 'shipping_vat_cents', 'prices_excl',
        'excl_cents', 'vat_cents', 'total_incl_cents', 'note', 'vat_shifted', 'vat_number', 'vat_check', 'paid_at', 'cancelled_at',
        'created_at', 'updated_at', 'dropshipping', 'dropship_proof_email', 'allow_partial', 'quote_id', 'source', 'bank_transfer',
        'stock_hold_until', 'reserved_until', 'reservation_released_at', 'eta', 'ordered_as_business', 'payment_registered_by',
        'deposit_deduction',
    ];

    /** The columns of an order list. */
    public const array LIST_COLUMNS = [
        'id', 'number', 'customer_id', 'customer_group', 'status', 'payment_method', 'pay_status', 'name', 'email',
        'shipping_method', 'total_incl_cents', 'paid_at', 'created_at', 'source', 'quote_id', 'bank_transfer',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'wholesale' => 'boolean',
            'deposit_deduction' => 'array',
            'prices_excl' => 'boolean',
            'vat_shifted' => 'boolean',
            'vat_check' => 'array',
            'dropshipping' => 'boolean',
            'allow_partial' => 'boolean',
            'bank_transfer' => 'boolean',
            'ordered_as_business' => 'boolean',
            'terms_accepted_at' => 'immutable_datetime',
            'packing_slip_printed_at' => 'datetime',
            'picking_started_at' => 'immutable_datetime',
            'picked_at' => 'immutable_datetime',
            'archived_at' => 'immutable_datetime',
            'address' => 'array',
            'billing_address' => 'array',
            'eta' => 'array',
            'shipping_excl_cents' => 'integer',
            'shipping_vat_cents' => 'integer',
            'excl_cents' => 'integer',
            'vat_cents' => 'integer',
            'total_incl_cents' => 'integer',
            'paid_at' => 'immutable_datetime',
            'stock_hold_until' => 'immutable_datetime',
            'reserved_until' => 'immutable_datetime',
            'reservation_released_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * Narrows a query on `web_orders` to the orders that are paid in advance and wait for that payment (Melding: TAK-0544).
     * Only status Nieuw: an order that went via a work order is invoiced there and never gets paid itself.
     *
     * @template TQuery of Builder<WebOrder>|QueryBuilder
     *
     * @param  TQuery  $query
     * @return TQuery
     */
    public static function awaitingPayment(Builder|QueryBuilder $query): Builder|QueryBuilder
    {
        $query->where('payment_method', self::ONLINE)->where('status', self::NEW)
            ->whereRaw('pay_status is distinct from ?', [self::PAY_PAID]);

        return $query;
    }

    /**
     * Narrows a query to the unpaid orders that hold stock without a deal on credit, for the limits at checkout (Melding:
     * TAK-0660). An order by bank transfer counts until its stock is free again, also after a failed online payment.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public static function holdingUnpaid(Builder $query): Builder
    {
        return self::awaitingPayment($query)->where(static fn (Builder $either) => $either
            ->where(static fn (Builder $online) => $online->where('bank_transfer', false)->where('pay_status', self::PAY_OPEN))
            ->orWhere(static fn (Builder $transfer) => $transfer->where('bank_transfer', true)->whereNull('reservation_released_at')));
    }

    /** For how many local days the order waits for its payment, or null when it waits for none. */
    public function waitingDays(): ?int
    {
        if ($this->payment_method !== self::ONLINE || $this->status !== self::NEW || $this->pay_status === self::PAY_PAID || $this->created_at === null) {
            return null;
        }

        return (int) $this->created_at->setTimezone('Europe/Amsterdam')->startOfDay()->diffInDays(now('Europe/Amsterdam')->startOfDay());
    }

    /**
     * A sales order (entered by hand or from a quote) that is paid up front because the customer may not order on account
     * (Melding: TAK-0371), or a shop order that the customer pays by bank transfer (Melding: TAK-0660). It waits for its
     * payment: unlike an online order it never lapses by itself, and its one reminder comes after days instead of an hour
     * (OrderPaymentReminders).
     */
    public function isPrepaidSale(): bool
    {
        return $this->payment_method === self::ONLINE && ($this->source !== self::SOURCE_SHOP || $this->bank_transfer);
    }

    /**
     * Narrows a query on `web_orders` with payment method online to the prepaid sales (isPrepaidSale), or to the orders
     * that are paid at the payment page of the shop.
     *
     * @template TQuery of Builder<WebOrder>|QueryBuilder
     *
     * @param  TQuery  $query
     * @return TQuery
     */
    public static function prepaidSales(Builder|QueryBuilder $query, bool $prepaid = true): Builder|QueryBuilder
    {
        $query->whereRaw($prepaid ? '(source <> ? or bank_transfer)' : '(source = ? and not bank_transfer)', [self::SOURCE_SHOP]);

        return $query;
    }

    /**
     * @return HasMany<WebOrderLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(WebOrderLine::class)->orderBy('position');
    }

    /**
     * The customer's own packing slip of a dropshipping order (ADR 0093); load it without `data` unless the PDF is needed.
     *
     * @return HasOne<WebOrderSlip, $this>
     */
    public function slip(): HasOne
    {
        return $this->hasOne(WebOrderSlip::class);
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * Whether a token opens this order without signing in. The link in the mails of a guest stops after GUEST_LINK_YEARS: long
     * enough for the delivery, a return and the usual warranty, but an old mail does not show an address for ever.
     */
    public function opensWithGuestToken(?string $token): bool
    {
        return $this->customer_id === null && $this->guest_token_hash !== null && $token !== null && $token !== ''
            && $this->created_at !== null && $this->created_at->addYears(self::GUEST_LINK_YEARS)->isFuture()
            && hash_equals($this->guest_token_hash, self::hashToken($token));
    }

    /**
     * Orders that still have to be handled: new, or handed over to a work order that is not done yet. An order at a work order
     * keeps its status when the job is finished, so everything that asks "is this order closed?" uses this scope (ADR 0170).
     *
     * @param  Builder<self>  $query
     */
    public function scopeUnfinished(Builder $query): void
    {
        $query->where(static fn (Builder $open): Builder => $open->where('status', self::NEW)
            ->orWhere(static fn (Builder $handed): Builder => $handed->where('status', self::WORK_ORDER)->whereIn('id', self::runningWorkOrders())));
    }

    /**
     * The opposite: shipped, cancelled, or its work order is done, cancelled or gone.
     *
     * @param  Builder<self>  $query
     */
    public function scopeFinished(Builder $query): void
    {
        $query->where('status', '!=', self::NEW)
            ->where(static fn (Builder $done): Builder => $done->where('status', '!=', self::WORK_ORDER)->orWhereNotIn('id', self::runningWorkOrders()));
    }

    /**
     * @return Builder<WorkOrder>
     */
    private static function runningWorkOrders(): Builder
    {
        return WorkOrder::query()->select('web_order_id')->whereNotNull('web_order_id')->whereNull('deleted_at')->whereNotIn('status', [WorkOrder::DONE, WorkOrder::CANCELLED]);
    }
}
