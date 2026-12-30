<?php

namespace App\Domains\Webshop\Orders;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Audit\AuditLog;
use App\Domains\Klanten\AddressParser;
use App\Domains\Klanten\CustomerDirectory;
use App\Domains\Stock\PhaseOutLimit;
use App\Domains\Webshop\Buyer;
use App\Domains\Webshop\OnAccount\OnAccount;
use App\Domains\Webshop\ShopPricer;
use App\Models\User;
use App\Support\Money;
use App\Support\Tenancy\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Sales orders that staff enter by hand (TAK-0040: an order that came in by WhatsApp, phone, mail or at the counter).
 * The prices of the lines are those of the customer, as the shop calculates them (ShopPricer); staff may override a
 * price, which is marked, or add a free text line. Confirming makes a normal order in the number series VO-<year>-0001
 * (the shop keeps WEB), on account when the customer may (OnAccount) and otherwise prepaid, with the free stock reserved and the rest waiting as backorder. A concept is not an
 * order (OrderDraft): it has no number.
 *
 * @phpstan-type EntryInput array{customer_id: string, shipping_method: string, shipping_excl_cents: int, vat_shift: bool, lines: list<array{code?: string|null, name?: string|null, qty: int, unit_excl_cents?: int|null, vat_rate?: int|null}>}
 * @phpstan-type EntryLine array{code: string|null, article_id: string|null, base_code: string|null, name: string, unit: string, qty: int, stock_per: int, vat_rate: int, unit_excl_cents: int, unit_incl_cents: int, line_excl_cents: int, line_incl_cents: int, list_excl_cents: int|null, overridden: bool, price_source: string|null, available: int|null, backorder: int, phase_out: bool}
 * @phpstan-type EntryTotals array{excl_cents: int, vat_cents: int, incl_cents: int, shipping_excl_cents: int, shipping_vat_cents: int, by_rate: list<array{rate: int, excl_cents: int, vat_cents: int}>}
 * @phpstan-type Entry array{lines: list<EntryLine>, totals: EntryTotals, business: bool, payment: array{method: string, reason: string|null}}
 */
final class ManualOrders
{
    public function __construct(
        private readonly ShopPricer $pricer,
        private readonly CustomerDirectory $customers,
        private readonly OrderPlacer $placer,
        private readonly OrderStock $stock,
        private readonly OrderConfirmations $confirmations,
        private readonly VatShift $vatShift,
        private readonly AuditLog $audit,
        private readonly Tenancy $tenancy,
        private readonly OnAccount $onAccount,
        private readonly OrderReservations $reservations,
        private readonly ArticleDirectory $articles,
        private readonly PhaseOutLimit $phaseOut,
    ) {}

    /**
     * The lines of the entry with the price of this customer, the free stock and the totals. Nothing is saved.
     *
     * @param  EntryInput  $input
     * @return Entry
     *
     * @throws OrderRefused
     */
    public function price(array $input): array
    {
        $profile = $this->customers->pricingProfile($input['customer_id']);
        if ($profile === null) {
            throw new OrderRefused(404, 'customer_not_found');
        }
        $buyer = Buyer::fromProfile($profile);
        $business = $buyer->isBusiness();
        $wanted = [];
        foreach ($input['lines'] as $line) {
            if (($line['code'] ?? null) !== null && $line['code'] !== '') {
                $wanted[] = ['code' => $line['code'], 'qty' => $line['qty']];
            }
        }
        $priced = [];
        if ($wanted !== []) {
            $cart = $this->pricer->price($wanted, $buyer);
            if ($cart['missing'] !== []) {
                throw new OrderRefused(422, 'unknown_article', ['codes' => $cart['missing']]);
            }
            foreach ($cart['lines'] as $line) {
                $priced[mb_strtoupper($line['code'])] = $line;
            }
        }

        $displays = $this->articles->stockDisplays(array_values(array_unique(array_column($priced, 'article_id'))));
        $lines = [];
        foreach ($input['lines'] as $line) {
            $code = $line['code'] ?? null;
            if ($code !== null && $code !== '') {
                $found = $priced[mb_strtoupper($code)] ?? null;
                if ($found === null) {
                    throw new OrderRefused(422, 'unknown_article', ['codes' => [$code]]);
                }
                $override = $line['unit_excl_cents'] ?? null;
                $amounts = $override === null
                    ? ['unit_excl_cents' => $found['unit_excl_cents'], 'unit_incl_cents' => $found['unit_incl_cents'], 'line_excl_cents' => $found['line_excl_cents'], 'line_incl_cents' => $found['line_incl_cents']]
                    : self::amounts($override, $found['qty'], $found['vat_rate'], $business);
                $factor = $found['packaging']['factor'] ?? 1;
                $lines[] = [
                    'code' => $found['code'],
                    'article_id' => $found['article_id'],
                    'base_code' => $found['base_code'],
                    'name' => $found['name'],
                    'unit' => $found['unit'],
                    'qty' => $found['qty'],
                    'stock_per' => $factor,
                    'vat_rate' => $found['vat_rate'],
                    ...$amounts,
                    'list_excl_cents' => $found['unit_excl_cents'],
                    'overridden' => $override !== null && $override !== $found['unit_excl_cents'],
                    'price_source' => $found['discount_source'] ?? ($found['promo'] !== null ? 'actie' : null),
                    'available' => $found['available'],
                    'backorder' => $found['available'] === null ? 0 : max(0, $found['qty'] - $found['available']),
                    // Never more than there is (Melding: TAK-0589): the screen says so before confirm() refuses.
                    'phase_out' => ($displays[$found['article_id']]['display'] ?? '') === ArticleDirectory::PHASE_OUT,
                ];

                continue;
            }
            $rate = $line['vat_rate'] ?? 21;
            $lines[] = [
                'code' => null,
                'article_id' => null,
                'base_code' => null,
                'name' => mb_substr(trim((string) ($line['name'] ?? '')), 0, 200),
                'unit' => '',
                'qty' => $line['qty'],
                'stock_per' => 1,
                'vat_rate' => $rate,
                ...self::amounts($line['unit_excl_cents'] ?? 0, $line['qty'], $rate, $business),
                'list_excl_cents' => null,
                'overridden' => false,
                'price_source' => null,
                'available' => null,
                'backorder' => 0,
                'phase_out' => false,
            ];
        }
        if ($input['vat_shift']) {
            $lines = array_map(static fn (array $line): array => [...$line, 'vat_rate' => 0, 'unit_incl_cents' => $line['unit_excl_cents'], 'line_incl_cents' => $line['line_excl_cents']], $lines);
        }

        $totals = self::totals($lines, $business, $input['shipping_excl_cents'], $input['vat_shift']);
        $decision = $this->onAccount->decide($input['customer_id'], $totals['incl_cents']);

        return ['lines' => $lines, 'totals' => $totals, 'business' => $business, 'payment' => ['method' => $decision['allowed'] ? WebOrder::ON_ACCOUNT : WebOrder::ONLINE, 'reason' => $decision['reason']]];
    }

    /**
     * Makes the order. Without an address the address of the customer card is used.
     *
     * @param  EntryInput  $input
     * @param  array{source: string, customer_reference: string|null, contact_person: string|null, desired_on: string|null, internal_note: string|null, source_message: string|null, send_confirmation: bool, address: array<string, string>|null, draft_id: string|null}  $details
     * @return array{order: WebOrder, shortages: list<array{article_id: string, wanted: int, reserved: int}>}
     *
     * @throws OrderRefused
     */
    public function confirm(array $input, array $details, User $actor): array
    {
        if ($input['shipping_method'] === 'ophalen' && $input['shipping_excl_cents'] !== 0) {
            throw new OrderRefused(422, 'pickup_has_shipping_cost');
        }
        $entry = $this->price($input);
        $profile = $this->customers->invoiceProfile($input['customer_id']);
        $pricing = $this->customers->pricingProfile($input['customer_id']);
        if ($profile === null || $pricing === null) {
            throw new OrderRefused(404, 'customer_not_found');
        }
        $company = $profile['company_name'];
        $person = $profile['name'];
        $address = $details['address'] ?? AddressParser::parse((string) $profile['address'], $person, $company);
        if (trim($address['street'] ?? '') === '' || trim($address['postcode'] ?? '') === '' || trim($address['city'] ?? '') === '') {
            throw new OrderRefused(422, 'address_missing');
        }
        $address = ['name' => $person, 'company' => $company, 'street' => $address['street'], 'house_number' => $address['house_number'] ?? '', 'postcode' => $address['postcode'], 'city' => $address['city'], 'country' => $address['country'] ?? 'NL'];

        $buyer = Buyer::fromProfile($pricing);
        $shift = $input['vat_shift'] ? $this->vatShift->decide($input['customer_id'], $buyer, $address['country'], $input['shipping_method']) : null;
        $evidence = $shift ?? $this->vatShift->recordOnly($input['customer_id']);
        $totals = $entry['totals'];
        $email = trim((string) $profile['email']);
        $phone = trim((string) $profile['phone']);

        $result = DB::transaction(function () use ($input, $details, $entry, $totals, $profile, $company, $address, $shift, $evidence, $buyer, $email, $phone): array {
            // The concept goes first: of two people who confirm it at once the second waits here and is refused (Melding: TAK-0529).
            if ($details['draft_id'] !== null && OrderDraft::query()->whereKey($details['draft_id'])->delete() !== 1) {
                throw new OrderRefused(409, 'draft_gone');
            }
            // Decided again under the lock of the customer: another order may have used the room under the maximum.
            $onAccount = $this->onAccount->decide($input['customer_id'], $totals['incl_cents'])['allowed'];
            $order = new WebOrder;
            $order->forceFill([
                'number' => $this->placer->nextNumberOf(OrderPlacer::SALES_PREFIX, CarbonImmutable::now('Europe/Amsterdam')->year),
                'customer_id' => $input['customer_id'],
                'customer_group' => $buyer->group,
                'wholesale' => $buyer->wholesale,
                'status' => WebOrder::NEW,
                'payment_method' => $onAccount ? WebOrder::ON_ACCOUNT : WebOrder::ONLINE,
                'pay_status' => $onAccount ? null : WebOrder::PAY_OPEN,
                'stock_hold_until' => $onAccount ? null : $this->reservations->accountHoldUntil(),
                'name' => mb_substr($company ?? $profile['name'], 0, 160),
                'email' => mb_substr($email, 0, 254),
                'phone' => $phone === '' ? null : mb_substr($phone, 0, 40),
                'address' => $address,
                'billing_address' => null,
                'shipping_method' => $input['shipping_method'],
                'shipping_excl_cents' => $totals['shipping_excl_cents'],
                'shipping_vat_cents' => $totals['shipping_vat_cents'],
                'prices_excl' => $entry['business'],
                'excl_cents' => $totals['excl_cents'],
                'vat_cents' => $totals['vat_cents'],
                'total_incl_cents' => $totals['incl_cents'],
                'note' => null,
                'vat_shifted' => $shift !== null,
                'vat_number' => $evidence['number'] ?? null,
                'vat_check' => $evidence['check'] ?? null,
                'source' => $details['source'],
                'customer_reference' => $details['customer_reference'],
                'contact_person' => $details['contact_person'],
                'desired_on' => $details['desired_on'],
                'internal_note' => $details['internal_note'],
                'source_message' => $details['source_message'],
            ])->save();

            $now = now();
            $rows = [];
            $stockLines = [];
            foreach ($entry['lines'] as $position => $line) {
                $rows[] = [
                    'id' => (string) Str::uuid(),
                    'tenant_id' => $this->tenancy->id(),
                    'web_order_id' => $order->id,
                    'position' => $position + 1,
                    'article_id' => $line['article_id'],
                    'code' => mb_substr((string) $line['code'], 0, 60),
                    'base_code' => mb_substr((string) ($line['base_code'] ?? $line['code']), 0, 60),
                    'name' => $line['name'],
                    'unit' => mb_substr($line['unit'] !== '' ? $line['unit'] : 'st', 0, 20),
                    'qty' => $line['qty'],
                    'stock_per' => $line['stock_per'],
                    'vat_rate' => $line['vat_rate'],
                    'unit_excl_cents' => $line['unit_excl_cents'],
                    'unit_incl_cents' => $line['unit_incl_cents'],
                    'line_excl_cents' => $line['line_excl_cents'],
                    'line_incl_cents' => $line['line_incl_cents'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                if ($line['article_id'] !== null) {
                    $stockLines[] = ['article_id' => $line['article_id'], 'qty' => $line['qty'] * $line['stock_per']];
                }
            }
            WebOrderLine::query()->insert($rows);
            $this->stock->lock();
            $this->phaseOut->guard(PhaseOutLimit::perArticle($stockLines));
            $shortages = $this->stock->reserveAvailable($order, $stockLines);
            $orderId = $order->id;
            DB::afterCommit(static fn () => WebOrderPlaced::dispatch($orderId));

            return ['order' => $order, 'shortages' => $shortages];
        });
        $order = $result['order'];
        $this->audit->record('bestelling_handmatig', $actor->id, ['order' => $order->number, 'source' => $details['source'], 'customer' => $input['customer_id']]);
        if ($details['send_confirmation'] && $email !== '') {
            $this->confirmations->send($order->id, false);
        }

        return $result;
    }

    /**
     * The amounts of a line at a given unit price, rounded as the shop does: a business price excludes VAT (VAT over the
     * line), a private price includes it (VAT inside the line).
     *
     * @return array{unit_excl_cents: int, unit_incl_cents: int, line_excl_cents: int, line_incl_cents: int}
     */
    public static function amounts(int $unitExcl, int $qty, int $rate, bool $business): array
    {
        $unitIncl = Money::incl($unitExcl, $rate);
        $lineExcl = $unitExcl * $qty;
        $lineIncl = $business ? Money::incl($lineExcl, $rate) : $unitIncl * $qty;
        if (! $business) {
            $lineExcl = $lineIncl - Money::vatInside($lineIncl, $rate);
        }

        return ['unit_excl_cents' => $unitExcl, 'unit_incl_cents' => $unitIncl, 'line_excl_cents' => $lineExcl, 'line_incl_cents' => $lineIncl];
    }

    /**
     * The VAT per rate of a stored order, shipping included, as its total was computed: once per rate. An order from before
     * that rule (Melding: TAK-0332), or from a quote, has the sum of its lines; the rows always add up to its VAT.
     *
     * @param  list<WebOrderLine>  $lines
     * @return list<array{rate: int, excl_cents: int, vat_cents: int}>
     */
    public static function vatRows(WebOrder $order, array $lines): array
    {
        return self::vatRowsOf(
            array_map(static fn (WebOrderLine $line): array => ['vat_rate' => $line->vat_rate, 'line_excl_cents' => $line->line_excl_cents, 'line_incl_cents' => $line->line_incl_cents], $lines),
            ['prices_excl' => $order->prices_excl, 'shipping_excl_cents' => $order->shipping_excl_cents, 'shipping_vat_cents' => $order->shipping_vat_cents, 'vat_shifted' => $order->vat_shifted, 'excl_cents' => $order->excl_cents, 'vat_cents' => $order->vat_cents],
        );
    }

    /**
     * The VAT per rate (vatRows) from the stored amounts themselves: the order page of the shop has the order as the API
     * gives it, not the model.
     *
     * @param  list<array{vat_rate: int, line_excl_cents: int, line_incl_cents: int}>  $amounts  The lines.
     * @param  array{prices_excl: bool, shipping_excl_cents: int, shipping_vat_cents: int, vat_shifted: bool, excl_cents: int, vat_cents: int}  $order
     * @return list<array{rate: int, excl_cents: int, vat_cents: int}>
     */
    public static function vatRowsOf(array $amounts, array $order): array
    {
        $totals = self::totals($amounts, $order['prices_excl'], $order['shipping_excl_cents'], $order['vat_shifted'], $order['shipping_vat_cents']);
        if ($totals['vat_cents'] === $order['vat_cents'] && $totals['excl_cents'] === $order['excl_cents']) {
            return $totals['by_rate'];
        }
        if ($order['shipping_excl_cents'] > 0) {
            $amounts[] = ['vat_rate' => $order['vat_shifted'] ? 0 : WebOrder::SHIPPING_VAT_RATE, 'line_excl_cents' => $order['shipping_excl_cents'], 'line_incl_cents' => $order['shipping_excl_cents'] + $order['shipping_vat_cents']];
        }
        $rows = [];
        foreach ($amounts as $amount) {
            $rate = $amount['vat_rate'];
            $rows[$rate] ??= ['rate' => $rate, 'excl_cents' => 0, 'vat_cents' => 0];
            $rows[$rate]['excl_cents'] += $amount['line_excl_cents'];
            $rows[$rate]['vat_cents'] += $amount['line_incl_cents'] - $amount['line_excl_cents'];
        }
        krsort($rows);

        return array_values($rows);
    }

    /**
     * Totals per VAT rate with the shipping in its own rate (21%, none when the VAT is shifted). The VAT of a rate is
     * computed once over its lines and the shipping together, as the invoice does (InvoiceMath): order and invoice then
     * add up to the same cent (Melding: TAK-0332). With prices excluding VAT the shipping VAT is the part of the rate's
     * VAT the shipping adds; with prices including VAT the shipping keeps its own price including VAT.
     *
     * One in six prices including VAT cannot be worked out again from the amount excluding VAT (€ 10,00 is € 8,26 + € 1,74,
     * but 21% of € 8,26 is € 1,73), so with prices including VAT the VAT of the shipping comes along (Melding: TAK-0567).
     *
     * @param  list<array{vat_rate: int, line_excl_cents: int, line_incl_cents: int}>  $lines
     * @param  int|null  $shippingVat  The VAT inside a shipping price including VAT; null = 21% of the amount excluding VAT.
     * @return EntryTotals
     */
    public static function totals(array $lines, bool $business, int $shippingExcl, bool $shifted, ?int $shippingVat = null): array
    {
        $vatOfSum = static fn (int $sum, int $rate): int => $business ? Money::vatOf($sum, $rate) : Money::vatInside($sum, $rate);
        $sums = [];
        foreach ($lines as $line) {
            $sums[$line['vat_rate']] = ($sums[$line['vat_rate']] ?? 0) + ($business ? $line['line_excl_cents'] : $line['line_incl_cents']);
        }

        $shippingRate = $shifted ? 0 : WebOrder::SHIPPING_VAT_RATE;
        $ownShippingVat = $business || $shifted || $shippingVat === null || $shippingExcl === 0 ? Money::vatOf($shippingExcl, $shippingRate) : $shippingVat;
        $linesOfRate = $sums[$shippingRate] ?? 0;
        $shippingVat = $ownShippingVat;
        if ($shippingExcl > 0) {
            $sums[$shippingRate] = $linesOfRate + ($business ? $shippingExcl : $shippingExcl + $ownShippingVat);
            if ($business) {
                $shippingVat = $vatOfSum($sums[$shippingRate], $shippingRate) - $vatOfSum($linesOfRate, $shippingRate);
            }
        }

        krsort($sums);
        $rows = [];
        foreach ($sums as $rate => $sum) {
            $vat = $vatOfSum($sum, $rate);
            $rows[] = ['rate' => $rate, 'excl_cents' => $business ? $sum : $sum - $vat, 'vat_cents' => $vat];
        }
        $excl = array_sum(array_column($rows, 'excl_cents'));
        $vat = array_sum(array_column($rows, 'vat_cents'));

        return ['excl_cents' => $excl, 'vat_cents' => $vat, 'incl_cents' => $excl + $vat, 'shipping_excl_cents' => $shippingExcl, 'shipping_vat_cents' => $shippingVat, 'by_rate' => $rows];
    }
}
