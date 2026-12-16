<?php

namespace App\Domains\Quotes;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Audit\AuditLog;
use App\Domains\Invoices\QuoteInvoices;
use App\Domains\Klanten\AddressParser;
use App\Domains\Klanten\CustomerDirectory;
use App\Domains\Webshop\Orders\QuoteOrderPlacer;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\WorkOrders\QuoteWorkOrders;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * An accepted quote becomes a webshop order (ADR 0129, "Offerte omzetten naar bestelling" in the old app): the counting
 * lines with their prices, the discount as one line per VAT rate (so the order totals are exactly those of the
 * quote), VAT reverse charge, the customer and the delivery address of the quote. The quote is locked while it is
 * converted, so two clicks never make two orders. A quote with a work order or a deposit invoice is refused: the
 * order would reserve and invoice next to them.
 *
 * @phpstan-import-type QuoteOrderSpec from QuoteOrderPlacer
 * @phpstan-import-type QuoteOrderAddress from QuoteOrderPlacer
 * @phpstan-import-type QuoteOrderLine from QuoteOrderPlacer
 */
final class QuoteOrderConverter
{
    /** @var array<string, string> */
    private const array TEXTS = [
        'already_converted' => 'Deze offerte is al omgezet naar een bestelling.',
        'not_accepted' => 'Alleen een geaccordeerde offerte kan worden omgezet naar een bestelling.',
        'has_work_order' => 'Van deze offerte is al een werkorder gemaakt; omzetten naar een bestelling kan niet naast een werkorder. Verwijder de werkorder eerst als je liever een bestelling wilt.',
        'has_invoice' => 'Voor deze offerte is al een factuur of aanbetalingsfactuur gemaakt; de bestelling zou die niet verrekenen. Crediteer die factuur eerst of werk via de werkorder.',
        'empty' => 'Deze offerte heeft geen regels om te bestellen.',
        'totals_mismatch' => 'De regels van deze offerte tellen niet op tot het totaal; open en sla de offerte opnieuw op en probeer het dan nog eens.',
    ];

    public function __construct(
        private readonly QuoteBook $book,
        private readonly QuoteOrderPlacer $orders,
        private readonly QuoteWorkOrders $workOrders,
        private readonly QuoteInvoices $invoices,
        private readonly CustomerDirectory $customers,
        private readonly AuditLog $audit,
        private readonly ArticleDirectory $articles,
    ) {}

    /**
     * Converts the quote.
     *
     * @return array{order: WebOrder, shortages: list<array{article_id: string, wanted: int, reserved: int}>}
     *
     * @throws QuoteRefused
     */
    public function convert(Quote $quote, User $actor): array
    {
        $result = DB::transaction(function () use ($quote): array {
            $locked = $this->book->lock($quote->id);
            if ($this->orders->orderOf($locked->id) !== null) {
                throw self::refused('already_converted');
            }
            if ($locked->status !== Quote::ACCEPTED) {
                throw self::refused('not_accepted');
            }
            if ($this->workOrders->exists($locked->id)) {
                throw self::refused('has_work_order');
            }
            foreach ($this->invoices->forQuote($locked->id) as $invoice) {
                if ($invoice['kind'] === 'factuur' && ! $invoice['credited']) {
                    throw self::refused('has_invoice');
                }
            }
            $full = $this->book->fresh($locked->id);
            $spec = $this->specOf($full);
            if ($spec['lines'] === []) {
                throw self::refused('empty');
            }
            if (! self::addsUp($spec)) {
                throw self::refused('totals_mismatch');
            }

            return $this->orders->create($spec);
        });
        $this->audit->record('offerte_omgezet', $actor->id, ['quote' => $quote->id, 'number' => $quote->number, 'order' => $result['order']->number]);

        return $result;
    }

    /**
     * The order that follows the customer's online acceptance: the material and other non-labour lines at the quote
     * prices (the labour goes to the work order). The work order and the deposit invoice are made next to it, so those
     * two are no reason to refuse. A quote with a discount is left to the manual conversion: the discount also covers
     * the labour, so it cannot be split over the order lines without guessing.
     *
     * @return array{order: WebOrder, shortages: list<array{article_id: string, wanted: int, reserved: int}>}|null null when there is nothing to make
     *
     * @throws QuoteRefused
     */
    public function convertAutomatically(string $quoteId): ?array
    {
        $result = DB::transaction(function () use ($quoteId): ?array {
            $locked = $this->book->lock($quoteId);
            if ($this->orders->orderOf($locked->id) !== null) {
                throw self::refused('already_converted');
            }
            if ($locked->status !== Quote::ACCEPTED) {
                throw self::refused('not_accepted');
            }
            $spec = $this->specOf($this->book->fresh($locked->id), withoutLabour: true);
            if ($spec['lines'] === []) {
                return null;
            }

            $created = $this->orders->create($spec);
            // Inside the transaction: an audit failure rolls the order back, so the listener's fallback starts clean.
            $this->audit->record('offerte_automatisch_omgezet', null, ['quote' => $quoteId, 'order' => $created['order']->number]);

            return $created;
        });

        return $result;
    }

    /**
     * Whether an online acceptance of this quote makes an order by itself (see convertAutomatically): there is a
     * line to deliver and no discount. Pure: the mail listener asks it too, so the customer gets one mail either way.
     */
    public function appliesAutomatically(string $quoteId): bool
    {
        $quote = $this->book->fresh($quoteId);

        return $this->automaticLines($quote) !== [] && $quote->discount_cents === 0 && $quote->discount_bp === 0;
    }

    /**
     * The counting lines that go to an automatic order: everything but labour.
     *
     * @return list<QuoteLine>
     */
    private function automaticLines(Quote $quote): array
    {
        return array_values(array_filter($quote->lines->all(), static fn (QuoteLine $line): bool => $line->counts() && $line->section !== 'arbeid'));
    }

    /**
     * Articles for lines that carry a code but no article (typed by hand, API or AI connector): the order reserves and
     * picks them as the old app did through the code (old numbers count). Article groups and archived articles stay
     * unlinked (Melding: TAK-0128).
     *
     * @return array<string, string> upper-case code to article id
     */
    private function articlesOfUnlinkedLines(Quote $quote): array
    {
        $codes = [];
        foreach ($quote->lines as $line) {
            $code = trim((string) $line->code);
            if ($line->article_id === null && $code !== '') {
                $codes[] = $code;
            }
        }
        $ids = [];
        foreach ($codes === [] ? [] : $this->articles->byCodes($codes) as $code => $article) {
            if (! $article['is_group'] && ! $article['archived']) {
                $ids[$code] = $article['id'];
            }
        }

        return $ids;
    }

    /**
     * The order as the quote has it. Amounts come from the quote, never priced again.
     *
     * @return QuoteOrderSpec
     */
    private function specOf(Quote $quote, bool $withoutLabour = false): array
    {
        $reverse = $quote->vat_reverse_charge;
        $english = $quote->language === 'en';
        $lines = [];
        $byCode = $this->articlesOfUnlinkedLines($quote);
        foreach ($quote->lines as $line) {
            if (! $line->counts() || ($withoutLabour && $line->section === 'arbeid')) {
                continue;
            }
            $rate = $reverse ? 0 : $line->vat_rate;
            $name = trim($line->description) !== '' ? trim($line->description) : (string) $line->code;
            $unit = (string) $line->unit;
            // An order counts whole units; a quote line in metres or hours (2,5) becomes 1 x the line amount, as the
            // import of old orders does. Such a line reserves no stock.
            $whole = $line->quantity_hundredths % 100 === 0 && $line->quantity_hundredths > 0;
            $qty = $whole ? intdiv($line->quantity_hundredths, 100) : 1;
            if (! $whole) {
                $name = mb_substr($name, 0, 170).' ('.self::quantity($line->quantity_hundredths).($unit !== '' ? ' '.$unit : '').')';
            }
            $unitExcl = $whole ? $line->netUnitPriceCents() : $line->amount_cents;
            $lines[] = [
                'article_id' => $whole ? ($line->article_id ?? $byCode[mb_strtoupper(trim((string) $line->code))] ?? null) : null,
                'code' => (string) $line->code,
                'name' => $name !== '' ? $name : '-',
                'unit' => $unit !== '' ? $unit : 'st',
                'qty' => $qty,
                'vat_rate' => $rate,
                'unit_excl_cents' => $unitExcl,
                'unit_incl_cents' => Money::incl($unitExcl, $rate),
                'line_excl_cents' => $line->amount_cents,
                'line_incl_cents' => Money::incl($line->amount_cents, $rate),
            ];
        }
        // Per VAT rate the difference between the lines and the base after discount: that is the discount on the rate.
        $rows = $quote->vat_breakdown['vat'] ?? [];
        $word = $english ? 'Discount' : 'Korting';
        $caption = $quote->discount_note !== null && trim($quote->discount_note) !== '' ? $word.': '.trim($quote->discount_note) : $word;
        foreach ($withoutLabour ? [] : $rows as $row) {
            $gross = 0;
            foreach ($lines as $line) {
                if ($line['vat_rate'] === $row['rate']) {
                    $gross += $line['line_excl_cents'];
                }
            }
            $discount = $row['excl_cents'] - $gross;
            if ($discount === 0 || $lines === []) {
                continue;
            }
            $lines[] = [
                'article_id' => null, 'code' => '', 'name' => count($rows) > 1 ? $caption.' ('.$row['rate'].'% btw)' : $caption, 'unit' => '',
                'qty' => 1, 'vat_rate' => $row['rate'], 'unit_excl_cents' => $discount, 'unit_incl_cents' => Money::incl($discount, $row['rate']),
                'line_excl_cents' => $discount, 'line_incl_cents' => Money::incl($discount, $row['rate']),
            ];
        }

        $customer = $quote->customer;
        $company = trim((string) ($customer['name'] ?? ''));
        $contact = trim((string) ($customer['contact'] ?? ''));
        $name = $contact !== '' ? $contact : $company;
        $companyName = $contact !== '' && $company !== '' ? $company : null;
        $billing = self::address((string) ($customer['address'] ?? ''), $name, $companyName);
        // The customer who accepted in the shop may have given another delivery address and a note for this order (TAK-0044).
        $chosen = is_array($quote->acceptance) && is_string($quote->acceptance['order_address'] ?? null) && trim($quote->acceptance['order_address']) !== '' ? trim($quote->acceptance['order_address']) : null;
        $orderNote = is_array($quote->acceptance) && is_string($quote->acceptance['order_note'] ?? null) && trim($quote->acceptance['order_note']) !== '' ? trim($quote->acceptance['order_note']) : null;
        $separate = $chosen !== null || (! $quote->delivery_same && trim((string) $quote->delivery_address) !== '');
        $deliveryText = $chosen ?? (string) $quote->delivery_address;
        $profile = $quote->customer_id !== null ? $this->customers->pricingProfile($quote->customer_id) : null;

        return [
            'quote_id' => $quote->id,
            'quote_number' => $quote->number,
            'customer_id' => $profile !== null ? $quote->customer_id : null,
            'business' => $reverse || ($profile['group'] ?? '') === 'zakelijk',
            'name' => $name !== '' ? $name : $quote->number,
            'email' => trim((string) ($customer['email'] ?? '')),
            'phone' => ($customer['phone'] ?? null) !== null && trim((string) $customer['phone']) !== '' ? trim((string) $customer['phone']) : null,
            'address' => $separate ? self::address($deliveryText, $name, $companyName) : $billing,
            'billing_address' => $separate ? $billing : null,
            'vat_shifted' => $reverse,
            'vat_number' => ($customer['vat_number'] ?? null) !== null ? mb_substr(trim((string) $customer['vat_number']), 0, 40) : null,
            'excl_cents' => $withoutLabour ? array_sum(array_column($lines, 'line_excl_cents')) : $quote->excl_cents,
            'vat_cents' => $withoutLabour ? array_sum(array_column($lines, 'line_incl_cents')) - array_sum(array_column($lines, 'line_excl_cents')) : $quote->vat_cents,
            'total_incl_cents' => $withoutLabour ? array_sum(array_column($lines, 'line_incl_cents')) : $quote->total_cents,
            'note' => $orderNote,
            'lines' => $lines,
        ];
    }

    /**
     * An address of the quote (lines: street and number, postcode and city, optionally the country) as the address of
     * an order.
     *
     * @return QuoteOrderAddress
     */
    public static function address(string $text, string $name, ?string $company): array
    {
        return AddressParser::parse($text, $name, $company);
    }

    /**
     * The lines add up to the totals of the quote: excl. VAT exactly, incl. VAT within one cent per line (each line
     * rounds its own VAT, the quote rounds per rate). Never an order whose lines and total differ.
     *
     * @param  QuoteOrderSpec  $spec
     */
    private static function addsUp(array $spec): bool
    {
        $excl = 0;
        $incl = 0;
        foreach ($spec['lines'] as $line) {
            $excl += $line['line_excl_cents'];
            $incl += $line['line_incl_cents'];
        }

        return $excl === $spec['excl_cents'] && abs($incl - $spec['total_incl_cents']) <= count($spec['lines']);
    }

    private static function refused(string $key): QuoteRefused
    {
        return new QuoteRefused(self::TEXTS[$key], 409, $key);
    }

    /** Hundredths as a Dutch quantity ("2,5"). */
    private static function quantity(int $hundredths): string
    {
        $text = rtrim(rtrim(number_format($hundredths / 100, 2, ',', ''), '0'), ',');

        return $text === '' ? '0' : $text;
    }
}
