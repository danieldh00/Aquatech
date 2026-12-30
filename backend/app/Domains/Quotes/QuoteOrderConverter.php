<?php

namespace App\Domains\Quotes;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Audit\AuditLog;
use App\Domains\Invoices\QuoteInvoices;
use App\Domains\Klanten\AddressParser;
use App\Domains\Klanten\CustomerDirectory;
use App\Domains\Webshop\Orders\OrderRefused;
use App\Domains\Webshop\Orders\QuoteOrderPlacer;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\WorkOrders\QuoteWorkOrders;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * An accepted quote becomes a webshop order (ADR 0129, "Offerte omzetten naar bestelling" in the old app), with the
 * prices of the quote, VAT reverse charge, the customer and the delivery address of the quote. The quote is locked
 * while it is converted, so two clicks never convert the same lines twice.
 *
 * Without a quote discount the conversion may be partial (TAK-0144): the employee picks lines and quantities of the
 * material, the labour goes to the work order, and what is not converted stays open on the quote for a next order.
 * Every order line remembers its quote line and quantity. A quote with a discount converts as a whole (labour
 * included, the discount as one line per VAT rate), because the discount cannot be split over parts without guessing.
 * A work order that carries the material or a final invoice of the quote is refused: the order would reserve and
 * invoice next to them. A deposit invoice is no reason to refuse: the first invoice of the order deducts it
 * (Invoices\QuoteDeposits).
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
        'installation' => 'Een offerte Installatie wordt een werkorder; het materiaal loopt via die werkorder. Alleen een offerte Handel wordt een bestelling.',
        'has_work_order' => 'Van deze offerte is al een werkorder met materiaal gemaakt; omzetten naar een bestelling kan niet naast die werkorder. Verwijder de werkorder eerst als je liever een bestelling wilt.',
        'has_invoice' => 'Voor deze offerte is al een eindfactuur gemaakt; de bestelling zou dubbel factureren. Crediteer die factuur eerst of werk via de werkorder.',
        'empty' => 'Deze offerte heeft geen regels om te bestellen.',
        'nothing_left' => 'Alle regels van deze offerte zijn al omgezet naar een bestelling.',
        'nothing_chosen' => 'Kies minstens één regel met een aantal om om te zetten.',
        'unknown_line' => 'Een gekozen regel hoort niet bij deze offerte of gaat niet naar een bestelling (arbeid gaat naar de werkorder).',
        'too_much' => 'Een gekozen aantal is groter dan wat nog open staat op de offerte.',
        'whole_units' => 'Kies hele aantallen: een bestelling telt in hele stuks.',
        'whole_line' => 'Een regel met een gebroken aantal (meters, uren) kan alleen in zijn geheel worden omgezet.',
        'discount_whole' => 'Deze offerte heeft een korting en kan alleen in zijn geheel worden omgezet.',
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
     * Converts the quote, or the chosen lines and quantities of it (TAK-0144). `labour` says the converted quote has
     * labour that belongs on a work order.
     *
     * @param  list<array{line_id: string, quantity_hundredths: int}>|null  $selection  null = everything still open
     * @return array{order: WebOrder, shortages: list<array{article_id: string, wanted: int, reserved: int}>, labour: bool}
     *
     * @throws QuoteRefused
     */
    public function convert(Quote $quote, User $actor, ?array $selection = null): array
    {
        $result = DB::transaction(function () use ($quote, $selection): array {
            $locked = $this->book->lock($quote->id);
            if ($locked->status !== Quote::ACCEPTED) {
                throw self::refused('not_accepted');
            }
            if (! $this->convertible($locked)) {
                throw self::refused('installation');
            }
            if ($this->workOrders->hasMaterial($locked->id)) {
                throw self::refused('has_work_order');
            }
            foreach ($this->invoices->forQuote($locked->id) as $invoice) {
                if ($invoice['kind'] === 'factuur' && ! $invoice['deposit'] && ! $invoice['credited']) {
                    throw self::refused('has_invoice');
                }
            }
            $full = $this->book->fresh($locked->id);
            if (self::discounted($full)) {
                if ($this->orders->hasLiveOrder($full->id)) {
                    throw self::refused('already_converted');
                }
                if ($selection !== null && ! self::coversAll($full, $selection)) {
                    throw self::refused('discount_whole');
                }
                $spec = $this->specOf($full);
                if ($spec['lines'] === []) {
                    throw self::refused('empty');
                }
                if (! self::addsUp($spec)) {
                    throw self::refused('totals_mismatch');
                }

                return [...$this->place($spec), 'labour' => false];
            }
            $picks = self::picks($full, $this->orders->converted($full->id), $selection);
            $hasLabour = array_filter($full->lines->all(), static fn (QuoteLine $line): bool => $line->counts() && $line->section === 'arbeid') !== [];

            return [...$this->place($this->partialSpecOf($full, $picks)), 'labour' => $hasLabour];
        });
        $this->audit->record('offerte_omgezet', $actor->id, ['quote' => $quote->id, 'number' => $quote->number, 'order' => $result['order']->number]);

        return $result;
    }

    /**
     * What is still open per material line of the quote, for the conversion screen: the counting lines that are not
     * labour, with their quantity, what orders already cover and the rest.
     *
     * @return array{discounted: bool, lines: list<array{id: string, code: string, description: string, unit: string, section: string, quantity_hundredths: int, converted_hundredths: int, open_hundredths: int, whole: bool, to_order: bool}>}
     */
    public function openLines(Quote $quote): array
    {
        $full = $this->book->fresh($quote->id);
        if (! $this->convertible($full)) {
            return ['discounted' => false, 'lines' => []];
        }
        $converted = $this->orders->converted($full->id);
        $lines = [];
        foreach ($full->lines as $line) {
            if (! $line->counts()) {
                continue;
            }
            $done = min($line->quantity_hundredths, $converted[$line->id]['hundredths'] ?? 0);
            $lines[] = [
                'id' => $line->id, 'code' => (string) $line->code, 'description' => $line->description, 'unit' => (string) $line->unit,
                'section' => $line->section, 'quantity_hundredths' => $line->quantity_hundredths, 'converted_hundredths' => $done,
                'open_hundredths' => max(0, $line->quantity_hundredths - $done), 'whole' => $line->quantity_hundredths % 100 === 0,
                'to_order' => $line->section !== 'arbeid',
            ];
        }

        return ['discounted' => self::discounted($full), 'lines' => $lines];
    }

    /**
     * Only a Handel quote becomes an order; one from before the kinds that already has an order may still convert its rest (ADR 0172).
     */
    private function convertible(Quote $quote): bool
    {
        return $quote->kind === Quote::TRADE || $this->orders->hasLiveOrder($quote->id);
    }

    /**
     * Whether the quote has a discount over the whole (line discounts are inside the line amounts), or a negative or
     * empty line that works as one: such a quote converts only as a whole.
     */
    private static function discounted(Quote $quote): bool
    {
        if ($quote->discount_cents !== 0 || $quote->discount_bp !== 0) {
            return true;
        }
        foreach ($quote->lines as $line) {
            if ($line->counts() && ($line->quantity_hundredths <= 0 || $line->amount_cents < 0)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the selection takes every counting line at its full quantity (the only way a discounted quote converts).
     *
     * @param  list<array{line_id: string, quantity_hundredths: int}>  $selection
     */
    private static function coversAll(Quote $quote, array $selection): bool
    {
        $chosen = [];
        foreach ($selection as $item) {
            $chosen[$item['line_id']] = ($chosen[$item['line_id']] ?? 0) + $item['quantity_hundredths'];
        }
        foreach ($quote->lines as $line) {
            if ($line->counts() && ($chosen[$line->id] ?? 0) !== $line->quantity_hundredths) {
                return false;
            }
        }

        return true;
    }

    /**
     * The material lines to convert with their quantity (hundredths) and amount excl. VAT. The part that completes a
     * quote line gets the rest of its amount, so the parts of a line always add up to the line exactly.
     *
     * @param  array<string, array{hundredths: int, excl_cents: int}>  $converted
     * @param  list<array{line_id: string, quantity_hundredths: int}>|null  $selection
     * @return list<array{line: QuoteLine, hundredths: int, excl_cents: int}>
     *
     * @throws QuoteRefused
     */
    private static function picks(Quote $quote, array $converted, ?array $selection): array
    {
        $open = [];
        foreach ($quote->lines as $line) {
            if (! $line->counts() || $line->section === 'arbeid' || $line->quantity_hundredths <= 0) {
                continue;
            }
            $rest = $line->quantity_hundredths - ($converted[$line->id]['hundredths'] ?? 0);
            if ($rest > 0) {
                $open[$line->id] = ['line' => $line, 'rest' => $rest];
            }
        }
        if ($open === []) {
            $any = array_filter($quote->lines->all(), static fn (QuoteLine $line): bool => $line->counts() && $line->section !== 'arbeid');
            throw self::refused($any === [] ? 'empty' : 'nothing_left');
        }
        $wanted = [];
        if ($selection === null) {
            foreach ($open as $id => $entry) {
                $wanted[$id] = $entry['rest'];
            }
        } else {
            foreach ($selection as $item) {
                if ($item['quantity_hundredths'] <= 0) {
                    continue;
                }
                if (! isset($open[$item['line_id']])) {
                    throw self::refused('unknown_line');
                }
                $wanted[$item['line_id']] = ($wanted[$item['line_id']] ?? 0) + $item['quantity_hundredths'];
            }
        }
        if ($wanted === []) {
            throw self::refused('nothing_chosen');
        }
        $picks = [];
        foreach ($open as $id => $entry) {
            $amount = $wanted[$id] ?? 0;
            if ($amount === 0) {
                continue;
            }
            $line = $entry['line'];
            if ($amount > $entry['rest']) {
                throw self::refused('too_much');
            }
            if ($line->quantity_hundredths % 100 !== 0 && $amount !== $entry['rest']) {
                throw self::refused('whole_line');
            }
            if ($line->quantity_hundredths % 100 === 0 && $amount % 100 !== 0) {
                throw self::refused('whole_units');
            }
            $excl = $amount === $entry['rest']
                ? $line->amount_cents - ($converted[$id]['excl_cents'] ?? 0)
                : Money::mulDiv($line->amount_cents, $amount, $line->quantity_hundredths);
            $picks[] = ['line' => $line, 'hundredths' => $amount, 'excl_cents' => $excl];
        }

        return $picks;
    }

    /**
     * The order that follows the customer's online acceptance of a Handel quote: all its lines at the quote prices, a
     * discount as one line per VAT rate. The deposit invoice is made next to it, so that is no reason to refuse.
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
            $full = $this->book->fresh($locked->id);
            if ($full->kind !== Quote::TRADE) {
                return null;
            }
            if (self::discounted($full)) {
                $spec = $this->specOf($full);
                if ($spec['lines'] === [] || ! self::addsUp($spec)) {
                    throw self::refused($spec['lines'] === [] ? 'empty' : 'totals_mismatch');
                }
            } else {
                try {
                    $spec = $this->partialSpecOf($full, self::picks($full, [], null));
                } catch (QuoteRefused) {
                    return null;
                }
            }

            $created = $this->place($spec);
            // Inside the transaction: an audit failure rolls the order back, so the listener's fallback starts clean.
            $this->audit->record('offerte_automatisch_omgezet', null, ['quote' => $quoteId, 'order' => $created['order']->number]);

            return $created;
        });

        return $result;
    }

    /**
     * Whether an online acceptance of this quote makes an order by itself (see convertAutomatically): a Handel quote
     * with a line to deliver. Pure: the mail listener asks it too, so the customer gets one mail either way.
     */
    public function appliesAutomatically(string $quoteId): bool
    {
        $quote = $this->book->fresh($quoteId);

        return $quote->kind === Quote::TRADE && $this->automaticLines($quote) !== [];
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
     * picks them as the old app did through the code (old numbers count). Article groups and articles archived by hand
     * stay unlinked (Melding: TAK-0128); what the app archived because it is sold out is linked, so its limit counts (TAK-0589).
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
            if (! $article['is_group'] && $article['bookable']) {
                $ids[$code] = $article['id'];
            }
        }

        return $ids;
    }

    /**
     * The whole quote as one order (a quote with a discount): every counting line, labour included, and the discount
     * as one line per VAT rate, so the order totals are exactly those of the quote. Amounts come from the quote.
     *
     * @return QuoteOrderSpec
     */
    private function specOf(Quote $quote): array
    {
        $lines = [];
        $byCode = $this->articlesOfUnlinkedLines($quote);
        foreach ($quote->lines as $line) {
            if ($line->counts()) {
                $lines[] = $this->orderLine($quote, $line, $line->quantity_hundredths, $line->amount_cents, $byCode);
            }
        }
        // Per VAT rate the difference between the lines and the base after discount: that is the discount on the rate.
        $rows = $quote->vat_breakdown['vat'] ?? [];
        $word = $quote->language === 'en' ? 'Discount' : 'Korting';
        $caption = $quote->discount_note !== null && trim($quote->discount_note) !== '' ? $word.': '.trim($quote->discount_note) : $word;
        foreach ($rows as $row) {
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

        return [...$this->headOf($quote), 'excl_cents' => $quote->excl_cents, 'vat_cents' => $quote->vat_cents, 'total_incl_cents' => $quote->total_cents, 'lines' => $lines];
    }

    /**
     * An order of the chosen parts of a quote without discount (TAK-0144); the totals are the sum of its lines.
     *
     * @param  list<array{line: QuoteLine, hundredths: int, excl_cents: int}>  $picks
     * @return QuoteOrderSpec
     */
    private function partialSpecOf(Quote $quote, array $picks): array
    {
        $byCode = $this->articlesOfUnlinkedLines($quote);
        $lines = [];
        foreach ($picks as $pick) {
            $lines[] = $this->orderLine($quote, $pick['line'], $pick['hundredths'], $pick['excl_cents'], $byCode);
        }
        $excl = array_sum(array_column($lines, 'line_excl_cents'));
        $incl = array_sum(array_column($lines, 'line_incl_cents'));

        return [...$this->headOf($quote), 'excl_cents' => $excl, 'vat_cents' => $incl - $excl, 'total_incl_cents' => $incl, 'lines' => $lines];
    }

    /**
     * One order line for (a part of) a quote line. An order counts whole units; a quote line in metres or hours (2,5)
     * becomes 1 x the line amount, as the import of old orders does. Such a line reserves nothing; its article and
     * quantity travel in `fraction_article_id` and `quote_hundredths`, and the stock is booked off when the order is
     * made (Melding: TAK-0331).
     *
     * @param  array<string, string>  $byCode
     * @return QuoteOrderLine
     */
    private function orderLine(Quote $quote, QuoteLine $line, int $hundredths, int $exclCents, array $byCode): array
    {
        $rate = $quote->vatRateOf($line);
        $name = trim($line->description) !== '' ? trim($line->description) : (string) $line->code;
        $unit = (string) $line->unit;
        $whole = $hundredths % 100 === 0 && $hundredths > 0;
        $qty = $whole ? intdiv($hundredths, 100) : 1;
        if (! $whole) {
            $name = mb_substr($name, 0, 170).' ('.self::quantity($hundredths).($unit !== '' ? ' '.$unit : '').')';
        }
        $unitExcl = $whole ? $line->netUnitPriceCents() : $exclCents;
        $articleId = $line->article_id ?? $byCode[mb_strtoupper(trim((string) $line->code))] ?? null;

        return [
            'article_id' => $whole ? $articleId : null,
            'fraction_article_id' => $whole ? null : $articleId,
            'code' => (string) $line->code,
            'name' => $name !== '' ? $name : '-',
            'unit' => $unit !== '' ? $unit : 'st',
            'qty' => $qty,
            'vat_rate' => $rate,
            'unit_excl_cents' => $unitExcl,
            'unit_incl_cents' => Money::incl($unitExcl, $rate),
            'line_excl_cents' => $exclCents,
            'line_incl_cents' => Money::incl($exclCents, $rate),
            'quote_line_id' => $line->id,
            'quote_hundredths' => $hundredths,
        ];
    }

    /**
     * Customer, addresses and VAT of an order from this quote.
     *
     * @return array{quote_id: string, quote_number: string, customer_id: string|null, business: bool, name: string, email: string, phone: string|null, address: QuoteOrderAddress, billing_address: QuoteOrderAddress|null, vat_shifted: bool, vat_number: string|null, note: string|null}
     */
    private function headOf(Quote $quote): array
    {
        $reverse = $quote->vat_reverse_charge;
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
            'note' => $orderNote,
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

    /**
     * @param  QuoteOrderSpec  $spec
     * @return array{order: WebOrder, shortages: list<array{article_id: string, wanted: int, reserved: int}>}
     *
     * @throws QuoteRefused
     */
    private function place(array $spec): array
    {
        try {
            return $this->orders->create($spec);
        } catch (OrderRefused $refused) {
            // Of a phased-out article less is left than the quote has (Melding: TAK-0589).
            throw new QuoteRefused($refused->getMessage(), $refused->status, $refused->reason);
        }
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
