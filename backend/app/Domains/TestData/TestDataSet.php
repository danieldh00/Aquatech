<?php

namespace App\Domains\TestData;

use App\Domains\Articles\Article;
use App\Domains\Articles\Composition\Compositions;
use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\InvoiceBook;
use App\Domains\Klanten\Customer;
use App\Domains\Orderpick\Shipment;
use App\Domains\Orderpick\ShipmentLine;
use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteBook;
use App\Domains\Stock\Quantity;
use App\Domains\Stock\StockLedger;
use App\Domains\Stock\StockMovement;
use App\Domains\Suppliers\Supplier;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\Orders\WebOrderLine;
use App\Domains\Webshop\Returns\WebReturn;
use App\Domains\Webshop\Returns\WebReturnLine;
use App\Domains\WorkOrders\WorkOrder;
use App\Domains\WorkOrders\WorkOrderBook;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * A fixed set of recognisable test data for the development environment (ADR 0167): customers, articles with stock,
 * webshop orders in every state (shipped ones inside and outside the return period), returns, quotes, work orders
 * and invoices. Everything carries a `TEST-` number or code and an @example.test address, so it never mails a real
 * customer and never takes a number from a real series. Users and the organisation are never touched.
 *
 * `fill()` only adds what is missing (by number or code), so it can run after every update; dates are relative to the
 * moment a record is made, so `TestDataReset` plus `fill()` gives a fresh set with returns inside their period again.
 */
final class TestDataSet
{
    /** Marker on invoices: a concept invoice has no number, so it is found by this reference. */
    public const string INVOICE_REFERENCE = 'TESTDATA';

    /** @var array<string, array{name: string, company: string|null, group: string, wholesale: bool, payment_days: int|null}> */
    public const array CUSTOMERS = [
        'testklant-particulier@example.test' => ['name' => 'Jan de Vries (test)', 'company' => null, 'group' => 'particulier', 'wholesale' => false, 'payment_days' => null],
        'testklant-zakelijk@example.test' => ['name' => 'Petra Groen (test)', 'company' => 'Testbedrijf Groen BV', 'group' => 'zakelijk', 'wholesale' => false, 'payment_days' => 30],
        'testklant-hovenier@example.test' => ['name' => 'Kees Hendriks (test)', 'company' => 'Testhovenier Hendriks', 'group' => 'zakelijk', 'wholesale' => true, 'payment_days' => 14],
    ];

    /** @var array<string, array{name: string, unit: string, cost: int, sale: int}> */
    public const array ARTICLES = [
        'TEST-SPR-10' => ['name' => 'Pop-up sproeier 10 cm (test)', 'unit' => 'st', 'cost' => 450, 'sale' => 1095],
        'TEST-PE-25' => ['name' => 'PE-buis 25 mm (test)', 'unit' => 'm', 'cost' => 60, 'sale' => 145],
        'TEST-KLEP-1' => ['name' => 'Magneetklep 1 inch (test)', 'unit' => 'st', 'cost' => 1800, 'sale' => 3995],
        'TEST-CTRL-6' => ['name' => 'Beregeningscomputer 6 zones (test)', 'unit' => 'st', 'cost' => 6500, 'sale' => 14900],
        'TEST-KOP-25' => ['name' => 'Koppeling 25 mm (test)', 'unit' => 'st', 'cost' => 90, 'sale' => 225],
        'TEST-DRUP-16' => ['name' => 'Druppelslang 16 mm (test)', 'unit' => 'm', 'cost' => 35, 'sale' => 89],
    ];

    /** A composed product (TAK-0373) of the articles above, with a few pieces already assembled. */
    public const string COMPOSED_CODE = 'TEST-SET-6';

    /** @var array<string, string> code => quantity per piece */
    private const array COMPOSED_PARTS = ['TEST-SPR-10' => '6', 'TEST-PE-25' => '12.5', 'TEST-KLEP-1' => '1'];

    public const string SUPPLIER_CODE = 'TEST';

    /** Stock every test article starts with. */
    private const int START_STOCK = 50;

    public function __construct(
        private readonly QuoteBook $quotes,
        private readonly InvoiceBook $invoices,
        private readonly WorkOrderBook $workOrders,
        private readonly StockLedger $stock,
        private readonly Compositions $compositions,
    ) {}

    /**
     * Adds every record of the set that is not there yet.
     *
     * @return array<string, int> per kind the number of records added
     */
    public function fill(): array
    {
        $added = [];
        $customers = $this->customers($added);
        $articles = $this->articles($added);
        $this->composedArticle($articles, $added);
        $this->supplier($added);
        $orders = $this->orders($customers, $articles, $added);
        $this->quoteSet($customers, $articles, $added);
        $this->workOrderSet($customers, $added);
        $this->invoiceSet($customers, $articles, $orders, $added);

        return array_filter($added);
    }

    /**
     * @param  array<string, int>  $added
     * @return array<string, Customer> by e-mail address
     */
    private function customers(array &$added): array
    {
        $result = [];
        foreach (self::CUSTOMERS as $email => $spec) {
            $customer = Customer::query()->where('email', $email)->first() ?? new Customer;
            if (! $customer->exists) {
                $customer->forceFill([
                    'name' => $spec['name'], 'company_name' => $spec['company'], 'email' => $email, 'phone' => '0612345678',
                    // One customer on account, the others pay up front (ADR 0173).
                    'on_account_allowed' => $email === 'testklant-zakelijk@example.test',
                    'address' => "Teststraat 1\n8071 AB Nunspeet", 'customer_group' => $spec['group'], 'wholesale' => $spec['wholesale'],
                    'wholesale_discount_bp' => $spec['wholesale'] ? 1000 : 0, 'payment_days' => $spec['payment_days'], 'document_language' => 'nl',
                ])->save();
                $added['klanten'] = ($added['klanten'] ?? 0) + 1;
            }
            $result[$email] = $customer;
        }

        return $result;
    }

    /**
     * @param  array<string, int>  $added
     * @return array<string, Article> by code
     */
    private function articles(array &$added): array
    {
        // Sets filled before TAK-0415 have the unit "stuk", which is not in the unit list, so those articles could not be saved.
        Article::query()->whereIn('code', [...array_keys(self::ARTICLES), self::COMPOSED_CODE])->where('unit', 'stuk')->update(['unit' => 'st']);
        $result = [];
        foreach (self::ARTICLES as $code => $spec) {
            $article = Article::query()->where('code', $code)->first() ?? new Article;
            if (! $article->exists) {
                DB::transaction(function () use ($article, $code, $spec): void {
                    $article->forceFill([
                        'code' => $code, 'name' => $spec['name'], 'unit' => $spec['unit'], 'vat_rate' => 21, 'price_mode' => 'vast',
                        'cost_price_cents' => $spec['cost'], 'sale_price_cents' => $spec['sale'], 'stock_managed' => true,
                        'notes' => 'Testdata: niet in de webshop gepubliceerd.',
                    ])->save();
                    $this->stock->book($article->id, self::START_STOCK * Quantity::SCALE, StockMovement::CORRECTION, 'testdata', 'Beginvoorraad testdata', null);
                });
                $added['artikelen'] = ($added['artikelen'] ?? 0) + 1;
            }
            $result[$code] = $article;
        }

        return $result;
    }

    /**
     * @param  array<string, Article>  $articles
     * @param  array<string, int>  $added
     */
    private function composedArticle(array $articles, array &$added): void
    {
        if (Article::query()->where('code', self::COMPOSED_CODE)->exists()) {
            return;
        }
        DB::transaction(function () use ($articles): void {
            $article = new Article;
            $article->forceFill([
                'code' => self::COMPOSED_CODE, 'name' => 'Beregeningsset 6 sproeiers (test)', 'unit' => 'st', 'vat_rate' => 21,
                'is_group' => false, 'price_mode' => Article::PRICE_PARTS, 'composition_fixed_cents' => 2500, 'stock_managed' => true,
                'notes' => 'Testdata: niet in de webshop gepubliceerd.',
            ])->save();
            $parts = [];
            foreach (self::COMPOSED_PARTS as $code => $quantity) {
                $parts[] = ['article_id' => $articles[$code]->id, 'quantity' => Quantity::parse($quantity)];
            }
            $this->compositions->save($article, $parts);
            $this->stock->book($article->id, 2 * Quantity::SCALE, StockMovement::CORRECTION, 'testdata', 'Beginvoorraad testdata', null);
        });
        $added['artikelen'] = ($added['artikelen'] ?? 0) + 1;
    }

    /** @param  array<string, int>  $added */
    private function supplier(array &$added): void
    {
        if (Supplier::query()->where('code', self::SUPPLIER_CODE)->exists()) {
            return;
        }
        (new Supplier)->forceFill([
            'name' => 'Testleverancier', 'code' => self::SUPPLIER_CODE, 'email' => 'leverancier@example.test',
            'order_email' => 'inkoop@example.test', 'city' => 'Nunspeet', 'country' => 'NL', 'payment_days' => 30,
        ])->save();
        $added['leveranciers'] = 1;
    }

    /**
     * Webshop and sales orders: open (unpaid online, on account), shipped (return possible, return asked, return approved,
     * return done and outside the period) and cancelled. Orders are on account or unpaid (never paid online), so no
     * test return ever asks Mollie for a refund, and they ship with own delivery, so no real DPD label is made by accident.
     *
     * @param  array<string, Customer>  $customers
     * @param  array<string, Article>  $articles
     * @param  array<string, int>  $added
     * @return array<string, WebOrder> by number
     */
    private function orders(array $customers, array $articles, array &$added): array
    {
        $private = $customers['testklant-particulier@example.test'];
        $business = $customers['testklant-zakelijk@example.test'];
        $gardener = $customers['testklant-hovenier@example.test'];
        // number => [customer, status, payment, pay status, shipped days ago, return status, lines [code => qty]]
        $specs = [
            'TEST-W-0001' => [$private, WebOrder::NEW, WebOrder::ONLINE, WebOrder::PAY_OPEN, null, null, ['TEST-SPR-10' => 6, 'TEST-PE-25' => 25]],
            'TEST-W-0002' => [$business, WebOrder::NEW, WebOrder::ON_ACCOUNT, null, null, null, ['TEST-KLEP-1' => 2, 'TEST-CTRL-6' => 1]],
            'TEST-W-0003' => [$gardener, WebOrder::NEW, WebOrder::ON_ACCOUNT, null, null, null, ['TEST-DRUP-16' => 50, 'TEST-KOP-25' => 4]],
            'TEST-W-0004' => [$business, WebOrder::SHIPPED, WebOrder::ON_ACCOUNT, null, 2, null, ['TEST-SPR-10' => 12, 'TEST-KOP-25' => 10]],
            'TEST-W-0005' => [$private, WebOrder::SHIPPED, WebOrder::ON_ACCOUNT, null, 5, WebReturn::REQUESTED, ['TEST-CTRL-6' => 1, 'TEST-KLEP-1' => 1]],
            'TEST-W-0006' => [$gardener, WebOrder::SHIPPED, WebOrder::ON_ACCOUNT, null, 8, WebReturn::APPROVED, ['TEST-PE-25' => 100, 'TEST-SPR-10' => 20]],
            'TEST-W-0007' => [$business, WebOrder::SHIPPED, WebOrder::ON_ACCOUNT, null, 30, WebReturn::COMPLETED, ['TEST-KLEP-1' => 3]],
            'TEST-W-0008' => [$private, WebOrder::CANCELLED, WebOrder::ONLINE, WebOrder::PAY_EXPIRED, null, null, ['TEST-DRUP-16' => 20]],
            // A consumer inside the return period (ADR 0173); the business order 0004 can only get a return from staff.
            'TEST-W-0009' => [$private, WebOrder::SHIPPED, WebOrder::ON_ACCOUNT, null, 2, null, ['TEST-KOP-25' => 6, 'TEST-DRUP-16' => 25]],
        ];

        $result = [];
        foreach ($specs as $number => [$customer, $status, $payment, $payStatus, $shippedDaysAgo, $returnStatus, $lines]) {
            $order = WebOrder::query()->where('number', $number)->first();
            if ($order === null) {
                $order = DB::transaction(fn (): WebOrder => $this->order($number, $customer, $status, $payment, $payStatus, $shippedDaysAgo, $returnStatus, $articles, $lines));
                $added['bestellingen'] = ($added['bestellingen'] ?? 0) + 1;
                $added['retouren'] = ($added['retouren'] ?? 0) + ($returnStatus === null ? 0 : 1);
            }
            $result[$number] = $order;
        }

        return $result;
    }

    /**
     * @param  array<string, Article>  $articles
     * @param  array<string, int>  $lines  code => quantity
     */
    private function order(string $number, Customer $customer, string $status, string $payment, ?string $payStatus, ?int $shippedDaysAgo, ?string $returnStatus, array $articles, array $lines): WebOrder
    {
        $now = CarbonImmutable::now();
        $placedAt = $now->subDays(($shippedDaysAgo ?? 0) + 1);
        $business = $customer->customer_group === 'zakelijk';
        $rows = [];
        $excl = 0;
        $incl = 0;
        foreach ($lines as $code => $qty) {
            $article = $articles[$code];
            $unitIncl = (int) $article->sale_price_cents;
            $unitExcl = (int) round($unitIncl / 1.21);
            $rows[] = ['article' => $article, 'qty' => $qty, 'unit_excl' => $unitExcl, 'unit_incl' => $unitIncl];
            $excl += $unitExcl * $qty;
            $incl += $unitIncl * $qty;
        }

        $order = new WebOrder;
        $order->forceFill([
            'number' => $number, 'customer_id' => $customer->id, 'customer_group' => $customer->customer_group, 'wholesale' => $customer->wholesale,
            'status' => $status, 'payment_method' => $payment, 'pay_status' => $payStatus, 'name' => $customer->company_name ?? $customer->name,
            'email' => $customer->email, 'phone' => $customer->phone, 'source' => $payment === WebOrder::ONLINE ? WebOrder::SOURCE_SHOP : 'telefoon',
            'address' => ['name' => $customer->name, 'company' => $customer->company_name, 'street' => 'Teststraat', 'house_number' => '1', 'postcode' => '8071 AB', 'city' => 'Nunspeet', 'country' => 'NL'],
            'billing_address' => null, 'shipping_method' => 'eigen', 'shipping_excl_cents' => 0, 'shipping_vat_cents' => 0, 'prices_excl' => $business,
            'excl_cents' => $excl, 'vat_cents' => $incl - $excl, 'total_incl_cents' => $incl, 'note' => 'Testdata',
            'paid_at' => $payStatus === WebOrder::PAY_PAID ? $placedAt : null, 'cancelled_at' => $status === WebOrder::CANCELLED ? $placedAt->addHour() : null,
            'created_at' => $placedAt, 'updated_at' => $placedAt,
        ])->save();

        $orderLines = [];
        foreach ($rows as $position => $row) {
            $line = new WebOrderLine;
            $line->forceFill([
                'web_order_id' => $order->id, 'position' => $position + 1, 'article_id' => $row['article']->id, 'code' => $row['article']->code,
                'base_code' => $row['article']->code, 'name' => $row['article']->name, 'unit' => $row['article']->unit ?? 'st', 'qty' => $row['qty'],
                'vat_rate' => 21, 'unit_excl_cents' => $row['unit_excl'], 'unit_incl_cents' => $row['unit_incl'],
                'line_excl_cents' => $row['unit_excl'] * $row['qty'], 'line_incl_cents' => $row['unit_incl'] * $row['qty'],
            ])->save();
            $orderLines[] = $line;
        }

        if ($shippedDaysAgo !== null) {
            $shippedAt = $now->subDays($shippedDaysAgo);
            $shipment = new Shipment;
            $shipment->forceFill(['web_order_id' => $order->id, 'number' => 1, 'carrier' => 'eigen', 'shipped_by_name' => 'Testdata', 'created_at' => $shippedAt, 'updated_at' => $shippedAt, 'mail_sent_at' => $shippedAt])->save();
            foreach ($orderLines as $line) {
                (new ShipmentLine)->forceFill(['shipment_id' => $shipment->id, 'web_order_line_id' => $line->id, 'qty' => $line->qty])->save();
            }
        }

        if ($returnStatus !== null) {
            $this->orderReturn($order, $orderLines[0], $returnStatus, $now->subDays(max(0, ($shippedDaysAgo ?? 1) - 1)));
        }

        return $order;
    }

    private function orderReturn(WebOrder $order, WebOrderLine $line, string $status, CarbonImmutable $askedAt): void
    {
        $decided = in_array($status, [WebReturn::APPROVED, WebReturn::COMPLETED], true);
        $return = new WebReturn;
        $return->forceFill([
            'web_order_id' => $order->id, 'number' => $order->number.'-R1', 'status' => $status, 'reason' => 'defect',
            'note' => 'Testretour: werkt niet na plaatsen.', 'decision_note' => $decided ? 'Goedgekeurd (testdata).' : '',
            'restocked' => $status === WebReturn::COMPLETED ? true : null,
            'decided_at' => $decided ? $askedAt->addDay() : null, 'completed_at' => $status === WebReturn::COMPLETED ? $askedAt->addDays(3) : null,
            'created_at' => $askedAt, 'updated_at' => $askedAt,
        ])->save();
        (new WebReturnLine)->forceFill(['web_return_id' => $return->id, 'web_order_line_id' => $line->id, 'requested_qty' => 1, 'qty' => 1])->save();
    }

    /**
     * @param  array<string, Customer>  $customers
     * @param  array<string, Article>  $articles
     * @param  array<string, int>  $added
     */
    private function quoteSet(array $customers, array $articles, array &$added): void
    {
        $today = CarbonImmutable::now('Europe/Amsterdam');
        $specs = [
            'TEST-O-0001' => ['testklant-particulier@example.test', Quote::DRAFT, 'Aanleg beregening achtertuin (test)'],
            'TEST-O-0002' => ['testklant-zakelijk@example.test', Quote::SENT, 'Beregening bedrijfsterrein (test)'],
            'TEST-O-0003' => ['testklant-hovenier@example.test', Quote::ACCEPTED, 'Druppelsysteem borders (test)'],
        ];
        foreach ($specs as $number => [$email, $status, $title]) {
            if (Quote::query()->where('number', $number)->exists()) {
                continue;
            }
            $customer = $customers[$email];
            DB::transaction(function () use ($customer, $articles, $title, $today, $number, $status): void {
                $quote = $this->quotes->create([
                    'customer_id' => $customer->id, 'title' => $title, 'quote_date' => $today->subDays(7)->format('Y-m-d'),
                    'valid_until' => $today->addDays(23)->format('Y-m-d'), 'reference' => 'Testdata',
                    'customer' => ['name' => $customer->company_name ?? $customer->name, 'contact' => $customer->name, 'address' => $customer->address, 'email' => $customer->email, 'phone' => $customer->phone],
                    'lines' => [
                        self::quoteLine($articles['TEST-SPR-10'], 8),
                        self::quoteLine($articles['TEST-PE-25'], 40),
                        self::quoteLine($articles['TEST-CTRL-6'], 1),
                    ],
                ], null);
                $quote->forceFill([
                    'number' => $number, 'status' => $status,
                    'sent_at' => $status === Quote::DRAFT ? null : $today->subDays(6), 'sent_to' => $status === Quote::DRAFT ? null : $customer->email,
                    'responded_at' => $status === Quote::ACCEPTED ? $today->subDays(2) : null,
                ])->save();
            });
            $added['offertes'] = ($added['offertes'] ?? 0) + 1;
        }
    }

    /** @return array{article_id: string, code: string, description: string, quantity_hundredths: int, unit: string|null, unit_price_cents: int, vat_rate: int, section: string} */
    private static function quoteLine(Article $article, int $qty): array
    {
        return [
            'article_id' => $article->id, 'code' => $article->code, 'description' => $article->name, 'quantity_hundredths' => $qty * 100,
            'unit' => $article->unit, 'unit_price_cents' => (int) round((int) $article->sale_price_cents / 1.21), 'vat_rate' => 21, 'section' => 'materiaal',
        ];
    }

    /**
     * @param  array<string, Customer>  $customers
     * @param  array<string, int>  $added
     */
    private function workOrderSet(array $customers, array &$added): void
    {
        $tomorrow = CarbonImmutable::now('Europe/Amsterdam')->addDay()->format('Y-m-d');
        $specs = [
            'TEST-WO-0001' => ['testklant-particulier@example.test', 'Lekkage hoofdleiding (test)', null],
            'TEST-WO-0002' => ['testklant-hovenier@example.test', 'Onderhoud beregening voorjaar (test)', $tomorrow],
        ];
        foreach ($specs as $number => [$email, $title, $date]) {
            if (WorkOrder::query()->where('number', $number)->exists()) {
                continue;
            }
            $customer = $customers[$email];
            DB::transaction(function () use ($customer, $title, $date, $number): void {
                $workOrder = $this->workOrders->standalone([
                    'title' => $title, 'customer_id' => $customer->id, 'planned_date' => $date, 'start_time' => $date === null ? null : '08:00',
                    'end_time' => $date === null ? null : '12:00', 'days' => 1, 'instructions' => 'Testdata: vrij te gebruiken.',
                    'customer' => ['name' => $customer->company_name ?? $customer->name, 'email' => (string) $customer->email, 'phone' => (string) $customer->phone, 'address' => 'Teststraat 1, 8071 AB Nunspeet'],
                ], null);
                $workOrder->forceFill(['number' => $number])->save();
            });
            $added['werkorders'] = ($added['werkorders'] ?? 0) + 1;
        }
    }

    /**
     * A concept invoice, an open one for a shipped order and a paid one. Numbers are in their own `TEST-F-` series, so
     * the real invoice series never moves; stock is not booked again (`stock_booked`).
     *
     * @param  array<string, Customer>  $customers
     * @param  array<string, Article>  $articles
     * @param  array<string, WebOrder>  $orders
     * @param  array<string, int>  $added
     */
    private function invoiceSet(array $customers, array $articles, array $orders, array &$added): void
    {
        $today = CarbonImmutable::now('Europe/Amsterdam');
        // sequence => [customer, status, web order, lines]; sequence 1 is the concept (no number)
        $specs = [
            1 => ['testklant-particulier@example.test', Invoice::DRAFT, null, ['TEST-KLEP-1' => 2]],
            2 => ['testklant-zakelijk@example.test', Invoice::FINAL, 'TEST-W-0004', ['TEST-SPR-10' => 12, 'TEST-KOP-25' => 10]],
            3 => ['testklant-zakelijk@example.test', Invoice::PAID, 'TEST-W-0007', ['TEST-KLEP-1' => 3]],
        ];
        $present = Invoice::query()->where('reference', self::INVOICE_REFERENCE)->pluck('number_sequence')->all();
        $hasConcept = Invoice::query()->where('reference', self::INVOICE_REFERENCE)->whereNull('number')->exists();
        foreach ($specs as $sequence => [$email, $status, $orderNumber, $lines]) {
            if ($status === Invoice::DRAFT ? $hasConcept : in_array($sequence, $present, true)) {
                continue;
            }
            $customer = $customers[$email];
            DB::transaction(function () use ($customer, $articles, $orders, $orderNumber, $lines, $sequence, $status, $today): void {
                $invoice = $this->invoices->create([
                    'customer_id' => $customer->id, 'invoice_date' => $today->subDays(10)->format('Y-m-d'), 'payment_days' => 14,
                    'reference' => self::INVOICE_REFERENCE,
                    'customer' => ['name' => $customer->company_name ?? $customer->name, 'contact' => $customer->name, 'address' => $customer->address, 'email' => $customer->email],
                    'lines' => array_map(static fn (string $code, int $qty): array => [
                        'article_id' => $articles[$code]->id, 'code' => $code, 'description' => $articles[$code]->name, 'quantity_hundredths' => $qty * 100,
                        'unit' => $articles[$code]->unit, 'unit_price_cents' => (int) round((int) $articles[$code]->sale_price_cents / 1.21), 'vat_rate' => 21,
                    ], array_keys($lines), array_values($lines)),
                ], ['source' => $orderNumber === null ? 'handmatig' : 'webshop', 'web_order_id' => $orderNumber === null ? null : $orders[$orderNumber]->id]);
                if ($status === Invoice::DRAFT) {
                    return;
                }
                $invoice->forceFill([
                    'number' => sprintf('TEST-F-%04d', $sequence), 'number_prefix' => 'TEST-F-', 'number_year' => (int) $today->format('Y'),
                    'number_sequence' => $sequence, 'status' => $status, 'finalized_at' => $today->subDays(10), 'stock_booked' => true,
                    'paid_at' => $status === Invoice::PAID ? $today->subDays(3) : null, 'paid_via' => $status === Invoice::PAID ? 'handmatig' : null,
                ])->save();
            });
            $added['facturen'] = ($added['facturen'] ?? 0) + 1;
        }
    }
}
