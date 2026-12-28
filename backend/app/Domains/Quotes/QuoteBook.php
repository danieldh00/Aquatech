<?php

namespace App\Domains\Quotes;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Klanten\CustomerDirectory;
use App\Domains\Quotes\Installation\InstallationCalculator;
use App\Domains\Quotes\Installation\InstallationInput;
use App\Domains\Quotes\Installation\PostContents;
use App\Domains\Quotes\Instalments\InstalmentPlans;
use App\Domains\Quotes\Instalments\PaymentSchedules;
use App\Domains\Quotes\Instalments\QuoteInstalment;
use App\Domains\Quotes\Terms\QuoteTermsFiles;
use App\Support\Tenancy\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Makes and changes quotes (ADR 0070). Every source (the screen, the AI connection through QuoteDrafts, the copy of a
 * quote) hands a draft with lines to create(); the totals are always computed here (QuoteMath), never taken from the
 * caller. Sending, the public link and the answer of the customer live in QuoteFlow.
 *
 * @phpstan-import-type QuoteTotals from QuoteMath
 * @phpstan-import-type WorkLine from InstallationCalculator
 * @phpstan-import-type Part from InstallationInput
 * @phpstan-import-type Plan from PaymentSchedules
 *
 * @phpstan-type DraftLine array{key?: string|null, article_id?: string|null, code?: string|null, description: string, quantity_hundredths: int, unit?: string|null, unit_price_cents: int, discount_type?: string|null, discount_bp?: int|null, discount_cents?: int|null, vat_rate: int, section: string, optional?: bool, selected?: bool, note?: string|null, note_checked?: bool, price_manual?: bool, minutes_hundredths?: int|null, time_manual?: bool, prefab?: bool, post?: array<array-key, mixed>|null}
 * @phpstan-type DraftCustomer array{name?: string|null, contact?: string|null, address?: string|null, email?: string|null, phone?: string|null, vat_number?: string|null}
 * @phpstan-type Draft array{customer_id?: string|null, title?: string|null, quote_date?: string|null, valid_until?: string|null, reference?: string|null, customer?: DraftCustomer, delivery_same?: bool, delivery_address?: string|null, intro?: string|null, terms?: string|null, internal_note?: string|null, discount_type?: string|null, discount_bp?: int|null, discount_cents?: int|null, discount_note?: string|null, payment_days?: int|null, language?: string|null, vat_reverse_charge?: bool, layout?: string|null, deposit_on?: bool, deposit_type?: string|null, deposit_bp?: int|null, deposit_cents?: int|null, payment_plan?: Plan|null, plan_id?: string|null, plan_title?: string|null, source?: string|null, kind?: string|null, installation?: array<array-key, mixed>|null, lines?: list<DraftLine>}
 */
final class QuoteBook
{
    public const int MAX_LINES = 400;

    /** A deposit in percent: 1 up to and including 90. */
    public const int MIN_DEPOSIT_BP = 100;

    public const int MAX_DEPOSIT_BP = 9000;

    public const array CUSTOMER_FIELDS = ['name' => 200, 'contact' => 200, 'address' => 400, 'email' => 200, 'phone' => 40, 'vat_number' => 30];

    public function __construct(
        private readonly QuoteSettings $settings,
        private readonly CustomerDirectory $customers,
        private readonly ArticleDirectory $articles,
        private readonly Tenancy $tenancy,
        private readonly InstallationCalculator $installation,
        private readonly PaymentSchedules $schedules,
        private readonly InstalmentPlans $plans,
    ) {}

    /**
     * Makes a quote with a new number. The owner is the user who makes it.
     *
     * @param  Draft  $draft
     * @param  string|null  $copyOf  the quote this draft was copied from
     *
     * @throws QuoteRefused
     */
    public function create(array $draft, ?string $ownerId, ?string $copyOf = null): Quote
    {
        $settings = $this->settings->get();
        $draft['kind'] = $this->kindFor($draft);
        $texts = QuoteSettings::texts($settings, $draft['kind']);
        $draft['intro'] = array_key_exists('intro', $draft) ? $draft['intro'] : $texts['intro'];
        $draft['terms'] = array_key_exists('terms', $draft) ? $draft['terms'] : $texts['terms'];

        if (! array_key_exists('payment_plan', $draft)) {
            $draft['payment_plan'] = ($draft['deposit_on'] ?? false) ? null : $this->schedules->defaultFor($draft['kind']);
        }

        return DB::transaction(function () use ($draft, $ownerId, $settings, $copyOf): Quote {
            $quote = new Quote;
            $quote->forceFill(['owner_id' => $ownerId]);
            $lines = $this->fill($quote, $draft);
            // The source is set once, when the quote is made; a later change of the content never moves it.
            $quote->forceFill(['source' => ($draft['source'] ?? null) === Quote::SOURCE_WEBSHOP ? Quote::SOURCE_WEBSHOP : null]);
            $quote->forceFill(['number' => $this->nextNumber($settings['number_prefix'], (int) $quote->quote_date->format('Y'))]);
            $quote->save();
            $this->writeLines($quote, $lines);
            $this->plans->store($quote, $draft['payment_plan'] ?? null, $copyOf);

            return $this->fresh($quote->id);
        });
    }

    /**
     * Replaces the content of a quote that is not locked. With the version of what the screen loaded, content that changed
     * since is never overwritten: the screen saves the whole quote, so the work of a colleague would be gone.
     *
     * @param  Draft  $draft
     *
     * @throws QuoteRefused
     */
    public function update(Quote $quote, array $draft, ?string $version = null): Quote
    {
        return DB::transaction(function () use ($quote, $draft, $version): Quote {
            $locked = $this->lock($quote->id);
            if ($locked->isLocked()) {
                throw QuoteRefused::text('locked');
            }
            if ($version !== null && $version !== $this->draftVersion($this->fresh($locked->id))) {
                throw QuoteRefused::text('changed_elsewhere');
            }
            $withPlan = array_key_exists('payment_plan', $draft);
            if (! $withPlan && QuoteInstalment::query()->where('quote_id', $locked->id)->exists()) {
                $draft['deposit_on'] = false;
            }
            $lines = $this->fill($locked, $draft);
            $locked->save();
            QuoteLine::query()->where('quote_id', $locked->id)->delete();
            $this->writeLines($locked, $lines);
            if ($withPlan) {
                $this->plans->store($locked, $draft['payment_plan']);
            }

            return $this->fresh($locked->id);
        });
    }

    /**
     * A new concept with the content of a quote (also of an accepted one: that is how an accepted quote is changed).
     */
    public function copy(Quote $quote, ?string $ownerId): Quote
    {
        $source = $this->fresh($quote->id);
        $draft = $this->draftOf($source);
        unset($draft['quote_date'], $draft['valid_until']);
        $draft['title'] = $source->title;
        // The date of the source would ask its instalment right after the acceptance; sending asks for a new one.
        foreach ($draft['payment_plan']['rows'] ?? [] as $index => $row) {
            $draft['payment_plan']['rows'][$index] = [...$row, 'due_on' => null];
        }

        $copy = $this->create($draft, $ownerId, $source->id);
        // The new quote is the answer to a customer who asked for one.
        Quote::query()->whereKey($source->id)->whereNotNull('renewal_requested_at')->update(['renewal_requested_at' => null]);

        return $copy;
    }

    /**
     * A fingerprint of everything the screen edits, internal notes and payment moments too; `version` is what the
     * customer sees. Keyed, so an amount that is hidden from the viewer cannot be guessed from it.
     */
    public function draftVersion(Quote $quote): string
    {
        return hash_hmac('sha256', 'quote-version:'.json_encode($this->draftOf($quote)), config()->string('app.key'));
    }

    /**
     * The draft that makes the same quote (for a copy).
     *
     * @return Draft
     */
    public function draftOf(Quote $quote): array
    {
        $lines = [];
        foreach ($quote->lines as $line) {
            if ($line->isOwnLine()) {
                continue;
            }
            $lines[] = [
                'key' => $line->line_key, 'article_id' => $line->article_id, 'code' => $line->code, 'description' => $line->description,
                'quantity_hundredths' => $line->quantity_hundredths, 'unit' => $line->unit, 'unit_price_cents' => $line->basePriceCents(),
                'price_manual' => $line->price_manual, 'minutes_hundredths' => $line->installation['minutes_hundredths'] ?? null,
                'time_manual' => $line->installation['time_manual'] ?? false, 'prefab' => $line->installation['prefab'] ?? false, 'post' => $line->installation['post'] ?? null,
                'discount_type' => $line->discount_type, 'discount_bp' => $line->discount_bp, 'discount_cents' => $line->discount_cents,
                'vat_rate' => $line->vat_rate, 'section' => $line->section, 'optional' => $line->optional, 'selected' => $line->selected,
                'note' => $line->note, 'note_checked' => $line->note_checked,
            ];
        }

        return [
            'customer_id' => $quote->customer_id, 'title' => $quote->title, 'quote_date' => $quote->quote_date->toDateString(),
            'valid_until' => $quote->valid_until->toDateString(), 'reference' => $quote->reference, 'customer' => $quote->customer,
            'delivery_same' => $quote->delivery_same, 'delivery_address' => $quote->delivery_address, 'intro' => $quote->intro,
            'terms' => $quote->terms, 'internal_note' => $quote->internal_note, 'discount_type' => $quote->discount_type,
            'discount_bp' => $quote->discount_bp, 'discount_cents' => $quote->discount_cents, 'discount_note' => $quote->discount_note,
            'payment_days' => $quote->payment_days, 'language' => $quote->language, 'vat_reverse_charge' => $quote->vat_reverse_charge,
            'layout' => $quote->layout, 'deposit_on' => $quote->deposit_on, 'deposit_type' => $quote->deposit_type,
            'deposit_bp' => $quote->deposit_bp, 'deposit_cents' => $quote->deposit_cents, 'payment_plan' => $this->plans->planOf($quote), 'plan_id' => $quote->plan_id,
            'plan_title' => $quote->plan_title, 'kind' => $quote->kind, 'installation' => $quote->installation, 'lines' => $lines,
        ];
    }

    /**
     * A draft worked out without saving it: the quote with its totals and the lines as they would be stored.
     *
     * @param  Draft  $draft
     * @return array{quote: Quote, lines: list<WorkLine>}
     *
     * @throws QuoteRefused
     */
    public function work(array $draft, ?Quote $stored = null): array
    {
        $quote = $stored === null ? new Quote : clone $stored;
        $draft['kind'] ??= $stored->kind ?? $this->kindFor($draft);
        $lines = $this->fill($quote, $draft);

        return ['quote' => $quote, 'lines' => $lines];
    }

    /**
     * The totals of a draft without saving it (ADR 0016: the SPA computes nothing). `lines` follows the lines of the
     * draft; for an Installatie quote every line also carries what the calculation says about it.
     *
     * @param  array{quote: Quote, lines: list<WorkLine>}  $worked  as work() gives it
     * @param  Draft  $draft
     * @return array{subtotal_cents: int, discount_total_cents: int, excl_cents: int, vat_cents: int, total_cents: int, vat: list<array{rate: int, excl_cents: int, vat_cents: int}>, sections: list<array{section: string, label: string, amount_cents: int}>, deposit_amount_cents: int, instalments: list<array{amount_cents: int}>, lines: list<array<string, mixed>>, installation: array<string, mixed>|null}
     */
    public static function preview(array $worked, array $draft): array
    {
        ['quote' => $quote, 'lines' => $lines] = $worked;

        return [
            'subtotal_cents' => $quote->subtotal_cents,
            'discount_total_cents' => $quote->discount_total_cents,
            'excl_cents' => $quote->excl_cents,
            'vat_cents' => $quote->vat_cents,
            'total_cents' => $quote->total_cents,
            'vat' => $quote->vat_breakdown['vat'] ?? [],
            'sections' => QuoteData::sections($quote->vat_breakdown['sections'] ?? []),
            'deposit_amount_cents' => self::depositAmount($quote),
            'instalments' => array_map(static fn (int $cents): array => ['amount_cents' => $cents], InstalmentPlans::amounts($quote->total_cents, array_column($draft['payment_plan']['rows'] ?? [], 'pct_bp'))),
            'lines' => array_map(static fn (array $line): array => [
                'amount_cents' => LineDiscount::amount($line),
                'contents' => PostContents::of(self::lineInstallation($line), $line['description']),
                ...($quote->kind === Quote::INSTALLATION ? [
                    ...QuoteData::lineWork($line['base_unit_price_cents'], $line['unit_price_cents'], self::lineInstallation($line)),
                    'travel_share_cents' => QuoteData::travelShare($line, $line['base_unit_price_cents']),
                ] : []),
            ], $lines),
            'installation' => QuoteData::installation($quote),
        ];
    }

    /**
     * The totals of a sent quote with the options the customer ticks on the public page (nothing is saved).
     *
     * @param  list<string>  $options
     * @return array<string, mixed>
     */
    public function previewOptions(Quote $quote, array $options): array
    {
        $chosen = array_flip($options);
        $lines = [];
        foreach ($quote->lines as $line) {
            $lines[] = [
                'section' => $line->section, 'quantity_hundredths' => $line->quantity_hundredths, 'unit_price_cents' => $line->unit_price_cents,
                'discount_type' => $line->discount_type, 'discount_bp' => $line->discount_bp, 'discount_cents' => $line->discount_cents,
                'vat_rate' => $line->vat_rate, 'optional' => $line->optional, 'selected' => $line->optional ? isset($chosen[$line->line_key]) : true,
            ];
        }
        $totals = QuoteMath::totals($lines, $quote->discount_type, $quote->discount_bp, $quote->discount_cents, $quote->vat_reverse_charge);

        return [
            'subtotal_cents' => $totals['subtotal_cents'],
            'discount_total_cents' => $totals['discount_total_cents'],
            'excl_cents' => $totals['excl_cents'],
            'vat_cents' => $totals['vat_cents'],
            'total_cents' => $totals['total_cents'],
            'vat' => $totals['vat'],
            'sections' => QuoteData::sections($totals['sections']),
            'deposit_amount_cents' => QuoteMath::deposit($quote->deposit_on, $quote->deposit_type, $quote->deposit_bp, $quote->deposit_cents, $totals['total_cents']),
            'lines' => array_map(static fn (QuoteLine $line): array => ['amount_cents' => $quote->showsPriceOf($line) ? $line->amount_cents : null], array_values($quote->lines->all())),
        ];
    }

    public static function depositAmount(Quote $quote): int
    {
        return QuoteMath::deposit($quote->deposit_on, $quote->deposit_type, $quote->deposit_bp, $quote->deposit_cents, $quote->total_cents);
    }

    public function fresh(string $id): Quote
    {
        return Quote::query()->select(Quote::COLUMNS)->with('lines')->whereKey($id)->firstOrFail();
    }

    public function lock(string $id): Quote
    {
        return Quote::query()->select(Quote::COLUMNS)->whereKey($id)->whereNull('deleted_at')->lockForUpdate()->firstOrFail();
    }

    /**
     * Recomputes and stores the totals from the stored lines (after the customer chose options).
     */
    public function retotal(Quote $quote): void
    {
        $lines = QuoteLine::query()->select(QuoteLine::COLUMNS)->where('quote_id', $quote->id)->orderBy('position')->get();
        $totals = QuoteMath::totals(array_values(array_map(static fn (QuoteLine $line): array => [
            'section' => $line->section, 'quantity_hundredths' => $line->quantity_hundredths, 'unit_price_cents' => $line->unit_price_cents,
            'discount_type' => $line->discount_type, 'discount_bp' => $line->discount_bp, 'discount_cents' => $line->discount_cents,
            'vat_rate' => $line->vat_rate, 'optional' => $line->optional, 'selected' => $line->selected,
        ], $lines->all())), $quote->discount_type, $quote->discount_bp, $quote->discount_cents, $quote->vat_reverse_charge);
        $quote->forceFill(self::totalColumns($totals))->save();
    }

    /**
     * Works out the hours and days of an Installatie quote again after the customer chose options, so the work order plans
     * the chosen work too. No price changes: the lines keep theirs, and the times, the hourly rate and the travel costs stay
     * as they were agreed.
     *
     * @throws QuoteRefused
     */
    public function recount(Quote $quote): void
    {
        $stored = $quote->installation['result'] ?? null;
        if ($quote->kind !== Quote::INSTALLATION || $quote->installation === null || ! is_array($stored)) {
            return;
        }
        $full = $this->fresh($quote->id);
        $lines = array_map(static fn (array $line): array => [
            ...$line, 'time_manual' => true,
            'post' => $line['post'] === null ? null : [...$line['post'], 'parts' => self::withFixedTimes($line['post']['parts'])],
        ], $this->checkedLines($this->draftOf($full)['lines'] ?? [], $full->kind));
        $block = InstallationInput::block($quote->installation);
        $block = [...$block, 'unplaced' => self::withFixedTimes($block['unplaced']), 'hourly_rate_cents' => is_int($stored['hourly_rate_cents'] ?? null) ? $stored['hourly_rate_cents'] : $block['hourly_rate_cents']];
        $block['travel']['installers'] ??= InstallationCalculator::travelOf($quote->installation)['installers'] ?? null;
        $result = $this->installation->apply($lines, $block, $this->settings->get(), $full->discount_type, $full->discount_bp, $full->discount_cents)['result'];
        $price = $result['labour_cents'] + (InstallationCalculator::travelOf($quote->installation)['amount_cents'] ?? 0);
        $quote->forceFill(['installation' => [...$quote->installation, 'result' => [
            ...$result,
            'travel' => $stored['travel'] ?? $result['travel'],
            'own_crew_result' => [...$result['own_crew_result'], 'price_cents' => $price, 'margin_cents' => $price - $result['own_crew_result']['cost_cents']],
        ]]])->save();
    }

    /**
     * Parts whose time no longer follows the article.
     *
     * @param  list<Part>  $parts
     * @return list<Part>
     */
    private static function withFixedTimes(array $parts): array
    {
        return array_map(static fn (array $part): array => [...$part, 'time_manual' => true], $parts);
    }

    /**
     * The version of the content the customer sees: a hash over number, texts, prices and lines without the internal
     * notes. The customer sends it back with the acceptance; when the quote changed in between, the answer is refused.
     */
    public static function version(Quote $quote): string
    {
        $lines = [];
        foreach ($quote->lines as $line) {
            $lines[] = [$line->line_key, $line->section, $line->code, $line->description, $line->quantity_hundredths, $line->unit,
                $line->unit_price_cents, $quote->vatRateOf($line), $line->optional, $line->selected,
                // Only a real discount enters the hash, so a quote without one keeps its version.
                ...(LineDiscount::has($line->discount_type, $line->discount_bp, $line->discount_cents) ? [$line->discount_type, $line->discount_bp, $line->discount_cents] : []),
                // The same for the contents of a post, which the customer only sees when they are shown.
                ...array_filter([PostContents::of($line->installation, $line->description)])];
        }

        // The customer agrees to the terms on the screen: another file is another quote. Without a file the version stays as it was.
        $terms = QuoteTermsFiles::current($quote->kind);

        return hash('sha256', (string) json_encode([
            $quote->number, $quote->title, $quote->quote_date->toDateString(), $quote->valid_until->toDateString(), $quote->customer,
            $quote->delivery_same, $quote->delivery_address, $quote->intro, $quote->terms, $quote->discount_type, $quote->discount_bp,
            $quote->discount_cents, $quote->discount_note, $quote->payment_days, $quote->language, $quote->vat_reverse_charge,
            $quote->layout, $quote->deposit_on, $quote->deposit_type, $quote->deposit_bp, $quote->deposit_cents, $lines,
            ...($terms === null ? [] : [$terms->content_hash]),
        ]));
    }

    /**
     * Fills the fields of a quote from a draft and computes its totals. Answers the lines as they are stored: with the
     * worked-out amounts of an Installatie quote and, for travel as a separate line, that line at the end.
     *
     * @param  Draft  $draft
     * @return list<WorkLine>
     *
     * @throws QuoteRefused
     */
    private function fill(Quote $quote, array $draft): array
    {
        $settings = $this->settings->get();
        $customerId = $draft['customer_id'] ?? null;
        $profile = null;
        if ($customerId !== null) {
            $profile = $this->customers->invoiceProfile($customerId);
            if ($profile === null) {
                throw QuoteRefused::text('unknown_customer', status: 422, field: 'customer_id');
            }
        }
        $customer = [];
        foreach (self::CUSTOMER_FIELDS as $field => $length) {
            $customer[$field] = self::nullable($draft['customer'][$field] ?? null, $length);
        }
        $reverse = (bool) ($draft['vat_reverse_charge'] ?? false);
        if ($reverse) {
            if ($profile === null || ! CustomerDirectory::foreignVatApproved($profile['vat_number'], $profile['vat_status'])) {
                throw QuoteRefused::text('reverse_needs_customer', status: 422, field: 'vat_reverse_charge');
            }
            // The VAT number on the quote is always the checked one of the customer, never typed.
            $customer['vat_number'] = $profile['vat_number'];
        }

        $date = self::date($draft['quote_date'] ?? null) ?? CarbonImmutable::now('Europe/Amsterdam')->startOfDay();
        $validUntil = self::date($draft['valid_until'] ?? null);
        if ($validUntil === null || $validUntil->lessThan($date)) {
            $validUntil = $date->addDays($settings['valid_days']);
        }
        $paymentDays = $draft['payment_days'] ?? $profile['payment_days'] ?? null;
        $discountType = ($draft['discount_type'] ?? 'pct') === 'amount' ? 'amount' : 'pct';
        $discountBp = $discountType === 'pct' ? max(0, min(10000, $draft['discount_bp'] ?? 0)) : 0;
        $discountCents = $discountType === 'amount' ? max(0, $draft['discount_cents'] ?? 0) : 0;
        $depositType = ($draft['deposit_type'] ?? 'pct') === 'amount' ? 'amount' : 'pct';
        $deliveryAddress = self::nullable($draft['delivery_address'] ?? null, 400);
        $deliverySame = ($draft['delivery_same'] ?? true) !== false || $deliveryAddress === null;

        $kind = ($draft['kind'] ?? $quote->kind) === Quote::INSTALLATION ? Quote::INSTALLATION : Quote::TRADE;
        $lines = $this->checkedLines($draft['lines'] ?? [], $kind);
        $installation = null;
        if ($kind === Quote::INSTALLATION) {
            $stored = $quote->installation ?? [];
            $block = InstallationInput::block([
                ...$stored, ...($draft['installation'] ?? []),
                // Someone who does not see the crew does not send it either: then it stays as it is.
                'own_crew' => $draft['installation']['own_crew'] ?? $stored['own_crew'] ?? null,
            ]);
            $worked = $this->installation->apply($lines, $block, $settings, $discountType, $discountBp, $discountCents);
            $lines = $worked['lines'];
            $installation = [...$worked['block'], 'result' => $worked['result']];
        } elseif (is_array($quote->installation['own_crew'] ?? null)) {
            // Handel has no crew, but whoever switches the kind back finds it again: that person may not even see it.
            $installation = ['own_crew' => $quote->installation['own_crew']];
        }
        $totals = QuoteMath::totals($lines, $discountType, $discountBp, $discountCents, $reverse);

        $quote->forceFill([
            'customer_id' => $customerId,
            'title' => (string) self::nullable($draft['title'] ?? null, 200),
            'quote_date' => $date,
            'valid_until' => $validUntil,
            'reference' => self::nullable($draft['reference'] ?? null, 120),
            'customer' => $customer,
            'customer_name' => $customer['name'] ?? '',
            'delivery_same' => $deliverySame,
            'delivery_address' => $deliverySame ? null : $deliveryAddress,
            'intro' => self::nullable($draft['intro'] ?? null, 4000),
            'terms' => self::nullable($draft['terms'] ?? null, 6000),
            'internal_note' => self::nullable($draft['internal_note'] ?? null, 2000),
            'discount_type' => $discountType,
            'discount_bp' => $discountBp,
            'discount_cents' => $discountCents,
            'discount_note' => self::nullable($draft['discount_note'] ?? null, 120),
            'payment_days' => $paymentDays === null ? null : max(0, min(365, $paymentDays)),
            'language' => ($draft['language'] ?? $profile['language'] ?? 'nl') === 'en' ? 'en' : 'nl',
            'vat_reverse_charge' => $reverse,
            'layout' => ($draft['layout'] ?? 'specificatie') === 'totaal' ? 'totaal' : 'specificatie',
            // A payment plan takes the place of the one deposit, which the customer sees on the quote.
            'deposit_on' => (bool) ($draft['deposit_on'] ?? false) && ($draft['payment_plan']['rows'] ?? []) === [],
            'deposit_type' => $depositType,
            'deposit_bp' => $depositType === 'pct' ? max(self::MIN_DEPOSIT_BP, min(self::MAX_DEPOSIT_BP, $draft['deposit_bp'] ?? 3000)) : 3000,
            'deposit_cents' => $depositType === 'amount' ? max(0, $draft['deposit_cents'] ?? 0) : 0,
            'plan_id' => array_key_exists('plan_id', $draft) ? self::uuid($draft['plan_id']) : $quote->plan_id,
            'plan_title' => array_key_exists('plan_title', $draft) ? self::nullable($draft['plan_title'], 200) : $quote->plan_title,
            'kind' => $kind,
            'installation' => $installation,
            ...self::totalColumns($totals),
        ]);

        return $lines;
    }

    /**
     * The kind of a new quote: what the draft says, else Installatie when it has lines a Handel quote cannot have or
     * comes from a plan, else the default of the customer.
     *
     * @param  Draft  $draft
     */
    private function kindFor(array $draft): string
    {
        if (isset(Quote::KINDS[$draft['kind'] ?? ''])) {
            return $draft['kind'];
        }
        if (($draft['plan_id'] ?? null) !== null) {
            return Quote::INSTALLATION;
        }
        $codes = $this->knownCodes($draft['lines'] ?? []);
        foreach ($draft['lines'] ?? [] as $line) {
            if (! self::fitsTrade($line['section'], $line['article_id'] ?? null, $line['code'] ?? null, $codes)) {
                return Quote::INSTALLATION;
            }
        }

        return ($draft['customer_id'] ?? null) === null ? Quote::TRADE : $this->customers->quoteKind($draft['customer_id']);
    }

    /**
     * A Handel quote has article lines only, next to the shipping costs. A line with only the code of an article (API, AI
     * connection) is an article line too.
     *
     * @param  array<string, mixed>  $codes  the known codes, in capitals
     */
    private static function fitsTrade(string $section, ?string $articleId, ?string $code, array $codes): bool
    {
        return ($section === 'materiaal' && ($articleId !== null || isset($codes[mb_strtoupper(trim((string) $code))]))) || $code === Quote::SHIPPING_CODE;
    }

    /**
     * The codes of lines without an article that belong to a known article.
     *
     * @param  list<DraftLine>  $lines
     * @return array<string, mixed>
     */
    private function knownCodes(array $lines): array
    {
        $codes = [];
        foreach ($lines as $line) {
            $code = trim((string) ($line['code'] ?? ''));
            if (($line['article_id'] ?? null) === null && $code !== '' && $line['section'] === 'materiaal') {
                $codes[] = $code;
            }
        }

        return $this->articles->byCodes($codes);
    }

    /**
     * What a line stores of the installation work: the post with its calculation, or the time of a material line.
     *
     * @param  WorkLine  $line
     * @return array<string, mixed>|null
     */
    private static function lineInstallation(array $line): ?array
    {
        if ($line['post'] !== null) {
            return ['post' => $line['post'], 'calc' => $line['calc'] ?? null];
        }

        $prefab = $line['prefab'] ? ['prefab' => true] : [];

        return $line['section'] === 'materiaal' && $line['article_id'] !== null
            ? ['minutes_hundredths' => $line['minutes_hundredths'], 'time_manual' => $line['time_manual'], ...$prefab] : ($prefab === [] ? null : $prefab);
    }

    /**
     * @param  QuoteTotals  $totals
     * @return array<string, mixed>
     */
    private static function totalColumns(array $totals): array
    {
        return [
            'subtotal_cents' => $totals['subtotal_cents'],
            'discount_total_cents' => $totals['discount_total_cents'],
            'excl_cents' => $totals['excl_cents'],
            'vat_cents' => $totals['vat_cents'],
            'total_cents' => $totals['total_cents'],
            'vat_breakdown' => ['vat' => $totals['vat'], 'sections' => $totals['sections']],
        ];
    }

    /**
     * The lines cut to size, with a known article or none, a known section and a unique key.
     *
     * @param  list<DraftLine>  $lines
     * @return list<WorkLine>
     *
     * @throws QuoteRefused
     */
    private function checkedLines(array $lines, string $kind): array
    {
        $lines = array_slice($lines, 0, self::MAX_LINES);
        $articleIds = array_values(array_filter(array_map(static fn (array $line): ?string => $line['article_id'] ?? null, $lines), is_string(...)));
        $known = $articleIds === [] ? [] : $this->articles->byIds($articleIds);
        $codes = $kind === Quote::TRADE ? $this->knownCodes($lines) : [];
        $keys = [];
        $out = [];
        foreach ($lines as $index => $line) {
            $articleId = $line['article_id'] ?? null;
            if ($articleId !== null && ! isset($known[$articleId])) {
                throw new QuoteRefused('Het artikel op regel '.($index + 1).' bestaat niet.', 422, 'unknown_article', 'lines.'.$index.'.article_id');
            }
            $section = array_key_exists($line['section'], Quote::SECTIONS) ? $line['section'] : 'overig';
            if ($kind === Quote::TRADE && ! self::fitsTrade($section, $articleId, $line['code'] ?? null, $codes)) {
                throw QuoteRefused::text('trade_articles_only', ['line' => $index + 1], 422, field: 'lines.'.$index.'.section');
            }
            if (in_array($line['key'] ?? null, InstallationCalculator::OWN_KEYS, true)) {
                continue;
            }
            // A post line without its content keeps a price as the typed amount; without a price the parts decide.
            $post = $kind === Quote::INSTALLATION && ($section === 'post' || ($section === 'arbeid' && is_array($line['post'] ?? null)))
                ? InstallationInput::post($line['post'] ?? ['amount_cents' => $line['unit_price_cents'] === 0 ? null : $line['unit_price_cents']]) : null;
            $key = self::nullable($line['key'] ?? null, 40);
            if ($key === null || isset($keys[$key])) {
                $key = Str::lower(Str::random(10));
            }
            $keys[$key] = true;
            $optional = (bool) ($line['optional'] ?? false);
            $note = self::nullable($line['note'] ?? null, 300);
            $vat = $line['vat_rate'];
            $out[] = [
                'key' => $key,
                'article_id' => $articleId,
                'code' => self::nullable($line['code'] ?? null, 40),
                'description' => mb_substr(trim($line['description']), 0, 500),
                'quantity_hundredths' => max(-100000000, min(100000000, $line['quantity_hundredths'])),
                'unit' => self::nullable($line['unit'] ?? null, 12),
                'unit_price_cents' => max(-1000000000, min(1000000000, $line['unit_price_cents'])),
                ...LineDiscount::normalize($line['discount_type'] ?? null, $line['discount_bp'] ?? null, $line['discount_cents'] ?? null),
                'vat_rate' => in_array($vat, [0, 9, 21], true) ? $vat : 21,
                'section' => $section,
                'optional' => $optional,
                'selected' => $optional && (bool) ($line['selected'] ?? false),
                'note' => $note,
                'note_checked' => $note !== null && (bool) ($line['note_checked'] ?? false),
                'base_unit_price_cents' => null,
                'price_manual' => (bool) ($line['price_manual'] ?? true),
                'minutes_hundredths' => isset($line['minutes_hundredths']) ? max(0, min(InstallationInput::MAX_MINUTES, $line['minutes_hundredths'])) : null,
                'time_manual' => (bool) ($line['time_manual'] ?? false),
                'prefab' => $kind === Quote::INSTALLATION && $section === 'materiaal' && ($line['prefab'] ?? false),
                'post' => $post,
            ];
        }

        return $out;
    }

    /**
     * @param  list<WorkLine>  $lines  as fill() gives them
     */
    private function writeLines(Quote $quote, array $lines): void
    {
        foreach ($lines as $position => $line) {
            $row = new QuoteLine;
            $row->forceFill([
                'quote_id' => $quote->id,
                'position' => $position + 1,
                'line_key' => $line['key'],
                'section' => $line['section'],
                'article_id' => $line['article_id'],
                'code' => $line['code'],
                'description' => $line['description'],
                'quantity_hundredths' => $line['quantity_hundredths'],
                'unit' => $line['unit'],
                'unit_price_cents' => $line['unit_price_cents'],
                'base_unit_price_cents' => $line['base_unit_price_cents'],
                'price_manual' => $line['price_manual'],
                'installation' => $quote->kind === Quote::INSTALLATION ? self::lineInstallation($line) : null,
                'discount_type' => $line['discount_type'],
                'discount_bp' => $line['discount_bp'],
                'discount_cents' => $line['discount_cents'],
                'amount_cents' => LineDiscount::amount($line),
                'vat_rate' => $line['vat_rate'],
                'optional' => $line['optional'],
                'selected' => $line['selected'],
                'note' => $line['note'],
                'note_checked' => $line['note_checked'],
            ])->save();
        }
    }

    /**
     * The next number of a prefix and year: `<prefix><year>-0001`. Deleted quotes count too (soft delete), so a number
     * never comes back. One writer per prefix and year at a time.
     */
    private function nextNumber(string $prefix, int $year): string
    {
        $head = $prefix.$year.'-';
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ['quotes:'.$this->tenancy->id().':'.$head]);
        $max = 0;
        $numbers = Quote::query()->where('number', 'like', str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $head).'%')->pluck('number');
        foreach ($numbers as $number) {
            $rest = is_string($number) ? substr($number, strlen($head)) : '';
            if (preg_match('/^\d+$/', $rest) === 1) {
                $max = max($max, (int) $rest);
            }
        }

        return $head.str_pad((string) ($max + 1), 4, '0', STR_PAD_LEFT);
    }

    private static function date(?string $value): ?CarbonImmutable
    {
        if ($value === null || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value, 'Europe/Amsterdam');

        return $date instanceof CarbonImmutable && $date->format('Y-m-d') === $value ? $date : null;
    }

    private static function uuid(?string $value): ?string
    {
        return $value !== null && Str::isUuid($value) ? $value : null;
    }

    private static function nullable(?string $value, int $length): ?string
    {
        $text = trim(mb_substr((string) $value, 0, $length));

        return $text === '' ? null : $text;
    }
}
