<?php

namespace App\Domains\Webshop\Orders;

use App\Domains\Klanten\CustomerDirectory;
use App\Domains\Klanten\VatCheckResult;
use App\Domains\Webshop\Buyer;
use App\Domains\Webshop\DeliveryTerms;
use App\Domains\Webshop\OnAccount\OnAccount;
use App\Domains\Webshop\PaymentOptions;
use App\Domains\Webshop\ShippingClasses\CartShipping;
use App\Domains\Webshop\ShippingSettings;
use App\Domains\Webshop\ShopPricer;
use App\Support\Tenancy\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Places a webshop order (ADR 0046). The cart is priced again here (ShopPricer), never taken from the shop. A guest
 * is always a private customer and pays up front, online or by bank transfer (Melding: TAK-0660); an order of a customer
 * goes on account only when that customer may (OnAccount).
 *
 * @phpstan-type Address array{name: string, company?: string|null, street: string, house_number: string, postcode: string, city: string, country: string}
 * @phpstan-type Eta array{text: string, min: int|null, max: int|null, day_type: string|null}
 * @phpstan-type NewOrder array{customer_id: string|null, name: string, email: string, phone: string|null, address: Address, billing_address: Address|null, shipping_method: string, shipping_excl_cents: int, shipping_vat_cents?: int, payment_method: string, note: string|null, dropship_proof_email?: string|null, lines: list<array{code: string, qty: int}>, vat_shift?: bool, vat_number?: string|null, eta?: Eta|null, ordered_as_business?: bool, bank_transfer?: bool, terms_version_id?: string|null}
 */
final class OrderPlacer
{
    /** Number prefix of the orders of the shop; sales orders of staff and quotes use VO (TAK-0040). */
    public const string WEB_PREFIX = 'WEB';

    /** Number prefix of a sales order entered by staff or made from a quote. */
    public const string SALES_PREFIX = 'VO';

    /** Guest orders per e-mail address per hour. */
    public const int GUEST_PER_HOUR = 3;

    /** Unpaid guest orders per e-mail address at a time. */
    public const int GUEST_OPEN = 2;

    /** Unpaid orders by bank transfer per customer at a time: each holds stock for days. */
    public const int TRANSFERS_OPEN = 10;

    public function __construct(
        private readonly ShopPricer $pricer,
        private readonly CustomerDirectory $customers,
        private readonly PaymentGateway $payments,
        private readonly OrderStock $stock,
        private readonly Tenancy $tenancy,
        private readonly OrderConfirmations $confirmations,
        private readonly VatShift $vatShift,
        private readonly DeliveryTerms $delivery,
        private readonly ShippingSettings $shipping,
        private readonly PaymentOptions $paymentOptions,
        private readonly CartShipping $classShipping,
        private readonly OnAccount $onAccount,
        private readonly OrderReservations $reservations,
    ) {}

    /**
     * A retry with the same Idempotency-Key (ADR 0090) gives the order of the first request again (`replayed` true),
     * never a second order. Only the SHA-256 of the key is stored.
     *
     * @param  NewOrder  $input
     * @return array{order: WebOrder, guest_token: string|null, replayed: bool}
     *
     * @throws OrderRefused
     */
    public function place(array $input, ?string $idempotencyKey = null): array
    {
        $keyHash = $idempotencyKey === null ? null : hash('sha256', $idempotencyKey);
        $requestHash = self::requestHash($input);
        if ($keyHash !== null) {
            $earlier = $this->replay($keyHash, $input, $requestHash);
            if ($earlier !== null) {
                return $earlier;
            }
        }

        $buyer = Buyer::guest();
        if ($input['customer_id'] !== null) {
            $profile = $this->customers->pricingProfile($input['customer_id']);
            if ($profile === null) {
                throw new OrderRefused(404, 'customer_not_found');
            }
            $buyer = Buyer::fromProfile($profile);
        }

        $method = $input['payment_method'];
        if ($input['customer_id'] === null && $method !== WebOrder::ONLINE) {
            throw new OrderRefused(422, 'guest_online_only');
        }
        // By bank transfer the order is a prepaid sale: it needs bank details to show, no payment provider.
        $transfer = $method === WebOrder::ONLINE && ($input['bank_transfer'] ?? false);
        // Resolved here: the instructions read the invoices, which lead back to placing orders.
        if ($transfer && ! app(PrepaymentInstructions::class)->transferReady()) {
            throw new OrderRefused(409, 'transfer_unavailable');
        }
        if ($method === WebOrder::ONLINE && ! $transfer && ! ($this->paymentOptions->onlineOn() && $this->payments->available())) {
            throw new OrderRefused(409, 'payment_unavailable');
        }
        // A method switched off in Beheer > Webshop > Verzenden (ADR 0123) is never accepted.
        if (! $this->shipping->offers($input['shipping_method'])) {
            throw new OrderRefused(409, 'shipping_method_off');
        }
        if ($input['shipping_method'] === 'ophalen' && $input['shipping_excl_cents'] !== 0) {
            throw new OrderRefused(422, 'pickup_is_free');
        }
        // Dropshipping (ADR 0093) needs an account (the slip is uploaded afterwards) and a delivery, as in the old shop.
        $proofEmail = $input['dropship_proof_email'] ?? null;
        if ($proofEmail !== null && $input['customer_id'] === null) {
            throw new OrderRefused(422, 'dropshipping_needs_account');
        }
        if ($proofEmail !== null && $input['shipping_method'] === 'ophalen') {
            throw new OrderRefused(422, 'dropshipping_no_pickup');
        }

        $cart = $this->pricer->price($input['lines'], $buyer, inShop: true);
        if (! $cart['ok'] || $cart['missing'] !== [] || $cart['lines'] === []) {
            throw new OrderRefused(409, 'cart_not_orderable', ['cart' => $cart]);
        }

        $this->guardDeliveryMethod($input['shipping_method'], $cart['lines']);
        // VAT shifted to the buyer (ADR 0092): asked by the shop, decided here (approved number, country, VIES).
        $shift = null;
        if ($input['vat_shift'] ?? false) {
            if ($input['customer_id'] === null) {
                throw new OrderRefused(422, 'vat_shift_guest');
            }
            $shift = $this->vatShift->decide($input['customer_id'], $buyer, $input['address']['country'], $input['shipping_method']);
        }

        // A customer with a VAT number but no shift asked for: kept as evidence only, the order keeps its VAT.
        // A logged-in private customer who typed a number at checkout gets it checked here (guests are consumers: the
        // shop shows them no field and a number they send anyway is ignored).
        $typed = $shift === null && $input['customer_id'] !== null && ! $buyer->isBusiness() ? $this->vatShift->typed($input['vat_number'] ?? null) : null;
        // "Ik bestel zakelijk, zonder bedenktijd" (Melding: TAK-0370) counts only with a VAT number VIES does not refuse.
        $asBusiness = ($input['ordered_as_business'] ?? false) && $typed !== null;
        if ($asBusiness && $typed['check']['status'] === VatCheckResult::INVALID) {
            throw new OrderRefused(422, 'business_vat_invalid');
        }
        $evidence = $shift ?? $typed ?? $this->vatShift->recordOnly($input['customer_id']);

        [$shippingExcl, $askedVat] = $this->classShippingOr($input, $cart, $buyer);
        $totals = $cart['totals'];
        // VAT once per rate over the lines and the shipping together, as the invoice computes it (Melding: TAK-0332);
        // with the VAT shifted every line counts at 0%.
        $totalLines = $shift === null ? $cart['lines'] : array_map(static fn (array $line): array => [...$line, 'vat_rate' => 0, 'line_incl_cents' => $line['line_excl_cents']], $cart['lines']);
        $orderTotals = ManualOrders::totals($totalLines, $totals['prices_excl'], $shippingExcl, $shift !== null, $askedVat);
        $shippingVat = $orderTotals['shipping_vat_cents'];
        $guestToken = $input['customer_id'] === null ? 'gst_'.Str::random(40) : null;

        $replayed = null;
        $order = DB::transaction(function () use ($input, $buyer, $cart, $totals, $shippingExcl, $shippingVat, $orderTotals, $shift, $evidence, $guestToken, $method, $transfer, $keyHash, $requestHash, $proofEmail, $asBusiness, &$replayed): WebOrder {
            if ($keyHash !== null) {
                // Serialised per key: a parallel retry waits here and then finds the first order.
                DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['web_orders:idempotency:'.$this->tenancy->id().':'.$keyHash]);
                $replayed = $this->replay($keyHash, $input, $requestHash);
                if ($replayed !== null) {
                    return $replayed['order'];
                }
            }
            // On account only for a customer it was switched on for (Melding: TAK-0371); online payment being off opens nothing.
            if ($method === WebOrder::ON_ACCOUNT) {
                $decision = $this->onAccount->decide($input['customer_id'], $orderTotals['incl_cents']);
                if (! $decision['allowed']) {
                    throw new OrderRefused(422, 'on_account_not_allowed', ['reason' => $decision['reason']]);
                }
            }
            if ($input['customer_id'] === null) {
                $this->guardGuest($input['email']);
            } elseif ($transfer) {
                $this->guardTransfers($input['customer_id']);
            }
            $order = new WebOrder;
            $order->forceFill([
                'number' => $this->nextNumber(CarbonImmutable::now('Europe/Amsterdam')->year),
                'customer_id' => $input['customer_id'],
                'customer_group' => $buyer->group,
                'wholesale' => $buyer->wholesale,
                'status' => WebOrder::NEW,
                'payment_method' => $method,
                'pay_status' => $method === WebOrder::ONLINE ? WebOrder::PAY_OPEN : null,
                'bank_transfer' => $transfer,
                'name' => $input['name'],
                'email' => $input['email'],
                'phone' => $input['phone'],
                'address' => $input['address'],
                'billing_address' => $input['billing_address'],
                'shipping_method' => $input['shipping_method'],
                'shipping_excl_cents' => $shippingExcl,
                'shipping_vat_cents' => $shippingVat,
                'prices_excl' => $totals['prices_excl'],
                'excl_cents' => $orderTotals['excl_cents'],
                'vat_cents' => $orderTotals['vat_cents'],
                'total_incl_cents' => $orderTotals['incl_cents'],
                'note' => $input['note'],
                'vat_shifted' => $shift !== null,
                'vat_number' => $evidence['number'] ?? null,
                'vat_check' => $evidence['check'] ?? null,
                'ordered_as_business' => $asBusiness,
                'terms_accepted_at' => isset($input['terms_version_id']) ? now() : null,
                'terms_version_id' => $input['terms_version_id'] ?? null,
                'dropshipping' => $proofEmail !== null,
                'dropship_proof_email' => $proofEmail,
                'eta' => $input['eta'] ?? null,
                'guest_token_hash' => $guestToken === null ? null : WebOrder::hashToken($guestToken),
                // Only for the link in the confirmation mail (ADR 0048); lookups use the hash.
                'guest_token_sealed' => $guestToken === null ? null : Crypt::encryptString($guestToken),
                'stock_hold_until' => match (true) {
                    $transfer => $this->reservations->accountHoldUntil(),
                    $method === WebOrder::ONLINE => now()->addMinutes(OrderReservations::PAY_HOLD_MINUTES),
                    default => null,
                },
                'reserved_until' => $method === WebOrder::ONLINE || $this->paymentOptions->accountHoldDays() === 0 ? null : now()->addDays($this->paymentOptions->accountHoldDays()),
                'idempotency_key_hash' => $keyHash,
                'idempotency_request_hash' => $keyHash === null ? null : $requestHash,
            ])->save();

            $now = now();
            $rows = [];
            $stockLines = [];
            foreach ($cart['lines'] as $position => $line) {
                $stockPer = $line['packaging']['factor'] ?? 1;
                $rows[] = [
                    'id' => (string) Str::uuid(),
                    'tenant_id' => $this->tenancy->id(),
                    'web_order_id' => $order->id,
                    'position' => $position + 1,
                    'article_id' => $line['article_id'],
                    // The present code, also when the cart still had an old number.
                    'code' => mb_strtoupper($line['base_code']).($line['packaging'] === null ? '' : '@'.$line['packaging']['code']),
                    'base_code' => $line['base_code'],
                    'name' => mb_substr($line['name'], 0, 200),
                    'unit' => $line['unit'],
                    'qty' => $line['qty'],
                    'stock_per' => $stockPer,
                    // With VAT shifted every line is 0% and incl. equals excl. (ADR 0092).
                    'vat_rate' => $shift === null ? $line['vat_rate'] : 0,
                    'unit_excl_cents' => $line['unit_excl_cents'],
                    'unit_incl_cents' => $shift === null ? $line['unit_incl_cents'] : $line['unit_excl_cents'],
                    'line_excl_cents' => $line['line_excl_cents'],
                    'line_incl_cents' => $shift === null ? $line['line_incl_cents'] : $line['line_excl_cents'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                $stockLines[] = ['article_id' => $line['article_id'], 'qty' => $line['qty'] * $stockPer];
            }
            WebOrderLine::query()->insert($rows);
            $this->stock->reserve($order, $stockLines);

            return $order;
        });

        if ($replayed !== null) {
            return $replayed;
        }
        WebOrderPlaced::dispatch($order->id);

        // An order on account is confirmed now, and one by bank transfer too (with the bank details); an online order once
        // it is paid (OrderPayments).
        if ($method !== WebOrder::ONLINE || $transfer) {
            $this->confirmations->send($order->id, false);
        }

        return ['order' => $order, 'guest_token' => $guestToken, 'replayed' => false];
    }

    /** Whether an order was already placed with this Idempotency-Key (a retry; the spam limits do not count it again). */
    public function isReplay(string $idempotencyKey): bool
    {
        return WebOrder::query()->where('idempotency_key_hash', hash('sha256', $idempotencyKey))->exists();
    }

    /** Whether this buyer already placed an order with this key; a guest is known by the e-mail address of the order. */
    public function isReplayOf(string $idempotencyKey, ?string $customerId, string $email): bool
    {
        $order = WebOrder::query()->where('idempotency_key_hash', hash('sha256', $idempotencyKey))->first(['id', 'customer_id', 'email']);

        return $order !== null && $order->customer_id === $customerId && ($customerId !== null || $order->email === $email);
    }

    /**
     * The order placed earlier with this Idempotency-Key, if any. The key belongs to the buyer and the request of the
     * first call: another customer (or a guest against a customer order), or the same key with other lines, address or
     * choices, gets 409 `idempotency_conflict`, never the earlier order.
     *
     * @param  NewOrder  $input
     * @return array{order: WebOrder, guest_token: string|null, replayed: bool}|null
     *
     * @throws OrderRefused
     */
    private function replay(string $keyHash, array $input, string $requestHash): ?array
    {
        $order = WebOrder::query()->where('idempotency_key_hash', $keyHash)->first();
        if ($order === null) {
            return null;
        }
        if ($order->customer_id !== $input['customer_id'] || ($input['customer_id'] === null && $order->email !== $input['email'])) {
            throw new OrderRefused(409, 'idempotency_conflict');
        }
        if ($order->idempotency_request_hash !== $requestHash) {
            throw new OrderRefused(409, 'idempotency_conflict');
        }
        $sealed = $order->guest_token_sealed;

        return ['order' => $order, 'guest_token' => is_string($sealed) ? Crypt::decryptString($sealed) : null, 'replayed' => true];
    }

    /**
     * SHA-256 over the whole order request (keys sorted), so a retry is only recognised when it asks for exactly the
     * same order. The version of the terms is ours, not the buyer's: a new text between two tries is still the same order.
     *
     * @param  array<array-key, mixed>  $input
     */
    private static function requestHash(array $input): string
    {
        // The VAT inside the shipping price follows from the settings, as the amount excl. VAT that is in the hash.
        unset($input['terms_version_id'], $input['shipping_vat_cents']);

        return hash('sha256', (string) json_encode(self::sortKeys($input), JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION));
    }

    /**
     * The array with its keys sorted at every level (lists keep their order).
     *
     * @param  array<array-key, mixed>  $value
     * @return array<array-key, mixed>
     */
    private static function sortKeys(array $value): array
    {
        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = self::sortKeys($item);
            }
        }
        if (! array_is_list($value)) {
            ksort($value);
        }

        return $value;
    }

    /**
     * Limits per e-mail address for guests (ADR 0048, as in the old shop): at most GUEST_PER_HOUR orders an hour, and
     * at most GUEST_OPEN unpaid ones at a time (they hold stock). Accounts have no such limit.
     *
     * @throws OrderRefused
     */
    private function guardGuest(string $email): void
    {
        // Inside the order transaction, serialised per address: parallel requests cannot all see zero orders.
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['web_orders:guest:'.$this->tenancy->id().':'.$email]);
        $guestOrders = WebOrder::query()->whereNull('customer_id')->where('email', $email);
        if ((clone $guestOrders)->where('created_at', '>', now()->subHour())->count() >= self::GUEST_PER_HOUR) {
            throw new OrderRefused(429, 'guest_limit');
        }
        $open = (clone $guestOrders)->where('status', WebOrder::NEW)->where('pay_status', WebOrder::PAY_OPEN)->count();
        if ($open >= self::GUEST_OPEN) {
            throw new OrderRefused(409, 'guest_open_orders');
        }
    }

    /**
     * At most TRANSFERS_OPEN unpaid orders by bank transfer per customer at a time, serialised per customer.
     *
     * @throws OrderRefused
     */
    private function guardTransfers(string $customerId): void
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['web_orders:transfers:'.$this->tenancy->id().':'.$customerId]);
        if (WebOrder::awaitingPayment(WebOrder::query())->where('customer_id', $customerId)->where('bank_transfer', true)->count() >= self::TRANSFERS_OPEN) {
            throw new OrderRefused(409, 'open_transfers');
        }
    }

    /**
     * The delivery rules of the articles (ADR 0093) may rule out the chosen method (for example pallet only from 100
     * pieces); pickup is always allowed. The shop offers only allowed methods, this is the check behind it.
     *
     * @param  list<array{article_id: string, qty: int, packaging: array{factor: int}|null}>  $lines
     *
     * @throws OrderRefused
     */
    private function guardDeliveryMethod(string $method, array $lines): void
    {
        if ($method === 'ophalen') {
            return;
        }
        $terms = $this->delivery->forArticles(array_values(array_unique(array_map(static fn (array $line): string => $line['article_id'], $lines))));
        $withRules = [];
        foreach ($lines as $line) {
            $withRules[] = ['qty' => $line['qty'] * ($line['packaging']['factor'] ?? 1), 'rules' => $terms[$line['article_id']]['rules'] ?? []];
        }
        if (in_array($method, DeliveryTerms::blockedMethods($withRules), true)) {
            throw new OrderRefused(409, 'shipping_method_not_allowed');
        }
    }

    /**
     * The shipping cost of a delivery (Melding: TAK-0080, ADR 0152): with shipping classes in the cart (delivery in the
     * Netherlands) the API calculates it itself and the amount the shop sent is replaced; a cart whose classes rule out
     * delivery (pickup only, or an island address with "niet") is refused. Without classes the shop's amount stays, with
     * the VAT inside it when the shop sent that (a price incl. VAT, Melding: TAK-0567).
     *
     * @param  NewOrder  $input
     * @param  array{lines: list<array{article_id: string, name: string, qty: int, packaging: array{code: string, name: string, factor: int}|null}>, totals: array{excl_cents: int}}  $cart
     * @return array{int, int|null} the amount excl. VAT and the VAT inside the price (null = 21% of the amount)
     *
     * @throws OrderRefused
     */
    private function classShippingOr(array $input, array $cart, Buyer $buyer): array
    {
        if ($input['shipping_method'] === 'ophalen') {
            return [$input['shipping_excl_cents'], $input['shipping_vat_cents'] ?? null];
        }
        $quote = $this->classShipping->quote($cart['lines'], CartShipping::typeOf($buyer), $cart['totals']['excl_cents'], $input['address']['country'], $input['address']['postcode']);
        if (! $quote['active']) {
            return [$input['shipping_excl_cents'], $input['shipping_vat_cents'] ?? null];
        }
        if (! $quote['delivery_possible']) {
            throw new OrderRefused(409, 'shipping_class_blocked', ['reason' => $quote['blocked_reason'], 'articles' => $quote['blocked_articles']]);
        }

        return [$quote['total_excl_cents'], null];
    }

    /** Next number WEB-<year>-0001 of the tenant, for an order placed in the shop. */
    public function nextNumber(int $year): string
    {
        return $this->nextNumberOf(self::WEB_PREFIX, $year);
    }

    /**
     * Next number <prefix>-<year>-0001 of the tenant in its own series: WEB for webshop orders, VO for the sales orders
     * entered by staff or made from a quote (TAK-0040). The transaction lock covers all series, so two orders never
     * take the same number.
     */
    public function nextNumberOf(string $prefix, int $year): string
    {
        $tenantId = $this->tenancy->id();
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['web_orders:'.$tenantId]);
        $head = $prefix.'-'.$year.'-';
        $row = DB::table('web_orders')
            ->where('tenant_id', $tenantId)
            ->where('number', 'like', $head.'%')
            // The sequence starts right after the head.
            ->selectRaw('max(CAST(substring(number from ?::int) AS integer)) as last_number', [mb_strlen($head) + 1])
            ->first();
        $last = $row === null ? null : ($row->last_number ?? null);

        return $head.str_pad((string) ((is_numeric($last) ? (int) $last : 0) + 1), 4, '0', STR_PAD_LEFT);
    }
}
