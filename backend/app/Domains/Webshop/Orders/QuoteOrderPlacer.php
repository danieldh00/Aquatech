<?php

namespace App\Domains\Webshop\Orders;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Stock\PhaseOutLimit;
use App\Domains\Stock\Quantity;
use App\Domains\Webshop\OnAccount\OnAccount;
use App\Domains\Webshop\ShopPricer;
use App\Support\Tenancy\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Makes a webshop order from an accepted quote (ADR 0129, as "Offerte omzetten naar bestelling" in the old app). The
 * domain Quotes builds the order (QuoteOrderConverter): lines, amounts and totals come from the quote and are never
 * priced again, so the customer pays what was accepted. The order is on account when the customer may (OnAccount) and
 * otherwise prepaid (Melding: TAK-0371), and is delivered with own transport;
 * the stock that is free is reserved, the rest waits. Only more of a phased-out
 * article than there is, is refused (Melding: TAK-0589). A quote can be converted in parts
 * (TAK-0144): every order line remembers its quote line and the quantity of it, so the rest stays open on the quote.
 * A quote line with a fractional quantity (2,5 m) cannot be an order line with an article (orders count whole units):
 * its stock is booked off when the order is made and comes back when the order is cancelled (Melding: TAK-0331).
 * A line that came from the shop in a packaging (code CODE@PAL) counts in that packaging: the stock moves per piece.
 *
 * @phpstan-type QuoteOrderAddress array{name: string, company: string|null, street: string, house_number: string, postcode: string, city: string, country: string}
 * @phpstan-type QuoteOrderLine array{article_id: string|null, code: string, name: string, unit: string, qty: int, vat_rate: int, unit_excl_cents: int, unit_incl_cents: int, line_excl_cents: int, line_incl_cents: int, quote_line_id?: string|null, quote_hundredths?: int|null, fraction_article_id?: string|null}
 * @phpstan-type QuoteOrderSpec array{quote_id: string, quote_number: string, customer_id: string|null, business: bool, name: string, email: string, phone: string|null, address: QuoteOrderAddress, billing_address: QuoteOrderAddress|null, vat_shifted: bool, vat_number: string|null, note?: string|null, excl_cents: int, vat_cents: int, total_incl_cents: int, lines: list<QuoteOrderLine>}
 */
final class QuoteOrderPlacer
{
    public function __construct(
        private readonly OrderPlacer $placer,
        private readonly OrderStock $stock,
        private readonly Tenancy $tenancy,
        private readonly OnAccount $onAccount,
        private readonly OrderReservations $reservations,
        private readonly OrderPayments $payments,
        private readonly ArticleDirectory $articles,
        private readonly PhaseOutLimit $phaseOut,
    ) {}

    /** The first order made from this quote, if any (cancelled ones included). */
    public function orderOf(string $quoteId): ?WebOrder
    {
        return WebOrder::query()->select(['id', 'number', 'status'])->where('quote_id', $quoteId)->orderBy('created_at')->orderBy('id')->first();
    }

    /**
     * Every order made from this quote, oldest first (TAK-0144: a quote converted in parts has more than one).
     *
     * @return list<array{id: string, number: string, status: string, total_incl_cents: int}>
     */
    public function ordersOf(string $quoteId): array
    {
        $orders = [];
        foreach (WebOrder::query()->select(['id', 'number', 'status', 'total_incl_cents', 'created_at'])->where('quote_id', $quoteId)->orderBy('created_at')->orderBy('id')->get() as $order) {
            $orders[] = ['id' => $order->id, 'number' => $order->number, 'status' => $order->status, 'total_incl_cents' => $order->total_incl_cents];
        }

        return $orders;
    }

    /** Whether the quote has an order that is not cancelled. */
    public function hasLiveOrder(string $quoteId): bool
    {
        return WebOrder::query()->where('quote_id', $quoteId)->where('status', '!=', WebOrder::CANCELLED)->exists();
    }

    /**
     * Which of these quotes have an order that is not cancelled.
     *
     * @param  list<string>  $quoteIds
     * @return list<string>
     */
    public function withLiveOrder(array $quoteIds): array
    {
        return $quoteIds === [] ? [] : array_values(array_filter(WebOrder::query()->whereIn('quote_id', $quoteIds)->where('status', '!=', WebOrder::CANCELLED)->distinct()->pluck('quote_id')->all(), is_string(...)));
    }

    /**
     * Per quote line what orders that are not cancelled already cover: the quantity of the quote line (hundredths) and
     * the amount excl. VAT. A cancelled order frees its lines again. Several quotes at once cost one query.
     *
     * @return array<string, array{hundredths: int, excl_cents: int}>
     */
    public function converted(string ...$quoteIds): array
    {
        $rows = WebOrderLine::query()
            ->join('web_orders', 'web_orders.id', '=', 'web_order_lines.web_order_id')
            ->whereIn('web_orders.quote_id', $quoteIds)->where('web_orders.status', '!=', WebOrder::CANCELLED)
            ->whereNotNull('web_order_lines.quote_line_id')
            ->groupBy('web_order_lines.quote_line_id')
            ->selectRaw('web_order_lines.quote_line_id AS quote_line_id, SUM(web_order_lines.quote_hundredths) AS hundredths, SUM(web_order_lines.line_excl_cents) AS excl_cents')
            ->toBase()->get();
        $out = [];
        foreach ($rows as $row) {
            if (is_string($row->quote_line_id)) {
                $out[$row->quote_line_id] = ['hundredths' => is_numeric($row->hundredths) ? (int) $row->hundredths : 0, 'excl_cents' => is_numeric($row->excl_cents) ? (int) $row->excl_cents : 0];
            }
        }

        return $out;
    }

    /**
     * Makes the order. Runs inside the transaction of the caller (that locks the quote); WebOrderPlaced follows after
     * the commit, so a supplier order is only prepared for an order that really exists.
     *
     * @param  QuoteOrderSpec  $spec
     * @return array{order: WebOrder, shortages: list<array{article_id: string, wanted: int, reserved: int}>}
     *
     * @throws OrderRefused
     */
    public function create(array $spec): array
    {
        // A quote is in prices excl. VAT, also for a private customer: the order and its invoice count the same way, with
        // the VAT once per rate, so quote, order, payment and invoice are the same amount.
        $totals = ManualOrders::totals($spec['lines'], true, 0, $spec['vat_shifted']);
        $onAccount = $this->onAccount->decide($spec['customer_id'], $totals['incl_cents'], $spec['quote_id'])['allowed'];
        $order = new WebOrder;
        $order->forceFill([
            'number' => $this->placer->nextNumberOf(OrderPlacer::SALES_PREFIX, CarbonImmutable::now('Europe/Amsterdam')->year),
            'customer_id' => $spec['customer_id'],
            'customer_group' => $spec['business'] ? 'zakelijk' : 'particulier',
            'wholesale' => false,
            'status' => WebOrder::NEW,
            'payment_method' => $onAccount ? WebOrder::ON_ACCOUNT : WebOrder::ONLINE,
            'pay_status' => $onAccount ? null : WebOrder::PAY_OPEN,
            'stock_hold_until' => $onAccount ? null : $this->reservations->accountHoldUntil(),
            'name' => mb_substr($spec['name'], 0, 160),
            'email' => mb_substr($spec['email'], 0, 254),
            'phone' => $spec['phone'] === null ? null : mb_substr($spec['phone'], 0, 40),
            'address' => $spec['address'],
            'billing_address' => $spec['billing_address'],
            'shipping_method' => 'eigen',
            'shipping_excl_cents' => 0,
            'shipping_vat_cents' => 0,
            'prices_excl' => true,
            'excl_cents' => $totals['excl_cents'],
            'vat_cents' => $totals['vat_cents'],
            'total_incl_cents' => $totals['incl_cents'],
            'note' => mb_substr('Uit offerte '.$spec['quote_number'].(($spec['note'] ?? null) !== null ? "\nProject: ".$spec['note'] : ''), 0, 1000),
            'vat_shifted' => $spec['vat_shifted'],
            'vat_number' => $spec['vat_shifted'] ? $spec['vat_number'] : null,
            'quote_id' => $spec['quote_id'],
            'source' => WebOrder::SOURCE_QUOTE,
        ])->save();

        $now = now();
        $rows = [];
        $stockLines = [];
        $fractions = [];
        $factors = $this->packagingFactors($spec['lines'], $spec['quote_number']);
        foreach ($spec['lines'] as $position => $line) {
            $factor = $factors[$position] ?? 1;
            $rows[] = [
                'id' => (string) Str::uuid(),
                'tenant_id' => $this->tenancy->id(),
                'web_order_id' => $order->id,
                'position' => $position + 1,
                'article_id' => $line['article_id'],
                'code' => mb_substr($line['code'], 0, 60),
                'base_code' => mb_substr($factor > 1 ? ShopPricer::split($line['code'])[0] : $line['code'], 0, 60),
                'name' => mb_substr($line['name'], 0, 200),
                'unit' => mb_substr($line['unit'], 0, 20),
                'qty' => $line['qty'],
                'stock_per' => $factor,
                'vat_rate' => $line['vat_rate'],
                'unit_excl_cents' => $line['unit_excl_cents'],
                'unit_incl_cents' => $line['unit_incl_cents'],
                'line_excl_cents' => $line['line_excl_cents'],
                'line_incl_cents' => $line['line_incl_cents'],
                'quote_line_id' => $line['quote_line_id'] ?? null,
                'quote_hundredths' => $line['quote_hundredths'] ?? null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            if ($line['article_id'] !== null) {
                $stockLines[] = ['article_id' => $line['article_id'], 'qty' => $line['qty'] * $factor];
            }
            if (($line['fraction_article_id'] ?? null) !== null && ($line['quote_hundredths'] ?? 0) > 0) {
                $fractions[] = ['article_id' => $line['fraction_article_id'], 'hundredths' => $line['quote_hundredths'] * $factor];
            }
        }
        WebOrderLine::query()->insert($rows);
        $this->stock->lock();
        $wanted = PhaseOutLimit::perArticle($stockLines);
        foreach ($fractions as $fraction) {
            $wanted[$fraction['article_id']] = ($wanted[$fraction['article_id']] ?? 0) + $fraction['hundredths'] * intdiv(Quantity::SCALE, 100);
        }
        $this->phaseOut->guard($wanted);
        $shortages = $this->stock->reserveAvailable($order, $stockLines);
        $this->stock->issueFractions($order, $fractions);
        if (! $onAccount) {
            // Keeps its part of the deposit, and is paid at once when that covers everything.
            $this->payments->settleCovered($order);
        }
        $orderId = $order->id;
        DB::afterCommit(static fn () => WebOrderPlaced::dispatch($orderId));

        return ['order' => $order, 'shortages' => $shortages];
    }

    /**
     * The pieces in one unit of each line that is sold in a packaging, by position. The quote keeps the cart code of the
     * shop (CODE@PAL), so an edited quote still says which packaging it is.
     *
     * @param  list<QuoteOrderLine>  $lines
     * @return array<int, int>
     */
    private function packagingFactors(array $lines, string $quoteNumber): array
    {
        $wanted = [];
        foreach ($lines as $position => $line) {
            $articleId = $line['article_id'] ?? $line['fraction_article_id'] ?? null;
            $packaging = mb_strtoupper(trim(ShopPricer::split($line['code'])[1]));
            if ($articleId !== null && $packaging !== '') {
                $wanted[$position] = [$articleId, $packaging];
            }
        }
        $known = $this->articles->packagingFactors(array_values(array_unique(array_column($wanted, 0))));
        $factors = [];
        foreach ($wanted as $position => [$articleId, $packaging]) {
            if (isset($known[$articleId][$packaging])) {
                $factors[$position] = $known[$articleId][$packaging];
            } else {
                Log::warning('Packaging of a quote line is gone: the order counts it per piece', ['quote' => $quoteNumber, 'code' => $lines[$position]['code']]);
            }
        }

        return $factors;
    }
}
