<?php

namespace App\Domains\Quotes;

use App\Domains\Quotes\Installation\CrewCosts;
use App\Domains\Quotes\Installation\InstallationCalculator;
use App\Domains\Quotes\Installation\InstallationInput;
use App\Domains\Quotes\Installation\TravelCosts;
use App\Domains\Webshop\Orders\QuoteOrderPlacer;
use App\Domains\WorkOrders\QuoteSource;
use App\Domains\WorkOrders\WorkOrder;
use App\Domains\WorkOrders\WorkOrderBook;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;

/**
 * What Werkorders reads from Offertes (ADR 0070, 0080): an accepted quote to plan as a work order (lines, customer,
 * work address = the delivery address when it differs) and the final invoice of the quote as a draft. Werkorders
 * never reads the quote tables itself.
 *
 * @phpstan-import-type QuotePost from WorkOrderBook
 * @phpstan-import-type QuoteJob from WorkOrderBook
 */
final class QuoteWorkOrderSource implements QuoteSource
{
    public function __construct(private readonly QuoteBook $book, private readonly QuoteInvoicer $invoicer, private readonly QuoteOrderPlacer $orders, private readonly QuoteSettings $settings) {}

    public function plannable(string $search, ?string $ownerId, int $limit): array
    {
        $quotes = Quote::query()->select(['id', 'number', 'title', 'customer', 'quote_date'])->whereNull('deleted_at')->where('status', 'akkoord')
            ->where('kind', Quote::INSTALLATION)
            ->when($ownerId !== null, static fn (Builder $query): Builder => $query->where('owner_id', $ownerId))
            ->whereNotIn('id', WorkOrder::live()->select('quote_id')->whereNotNull('quote_id'));
        foreach (array_slice(preg_split('/\s+/u', trim($search), -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 5) as $word) {
            $pattern = '%'.addcslashes($word, '%_\\').'%';
            $quotes->where(static fn (Builder $query): Builder => $query->whereLike('number', $pattern)->orWhereLike('title', $pattern)->orWhereLike('customer->name', $pattern));
        }

        return array_values($quotes->orderByDesc('created_at')->limit($limit)->get()->map(static fn (Quote $quote): array => [
            'id' => $quote->id, 'number' => $quote->number, 'title' => $quote->title, 'customer_name' => is_string($quote->customer['name'] ?? null) ? $quote->customer['name'] : '',
            'date' => $quote->quote_date->toDateString(),
        ])->all());
    }

    public function forWorkOrder(string $quoteId): ?array
    {
        if (preg_match('/^[0-9a-fA-F-]{36}$/', $quoteId) !== 1 || ! Quote::query()->whereKey($quoteId)->whereNull('deleted_at')->exists()) {
            return null;
        }
        $quote = $this->book->fresh($quoteId);
        // A Handel quote is delivered with a sales order; it never becomes a work order (ADR 0172).
        if ($quote->kind !== Quote::INSTALLATION) {
            return null;
        }
        $customer = [];
        foreach (['name', 'contact', 'address', 'email', 'phone'] as $field) {
            $value = $quote->customer[$field] ?? null;
            $customer[$field] = is_string($value) ? $value : null;
        }
        if (! $quote->delivery_same && $quote->delivery_address !== null) {
            $customer['address'] = $quote->delivery_address;
        }
        // Next to a sales order of this quote the order reserves, ships and invoices the material; the work order is the labour.
        $ordered = $this->orders->hasLiveOrder($quote->id);
        $lines = [];
        foreach ($quote->lines as $line) {
            if (! $line->counts() || ($ordered && $line->section === 'materiaal')) {
                continue;
            }
            $lines[] = [
                'section' => $line->section, 'article_id' => $line->article_id, 'code' => $line->code,
                'description' => $line->description, 'quantity_hundredths' => $line->quantity_hundredths, 'unit' => $line->unit, 'note' => $line->note,
                'prefab' => (bool) ($line->installation['prefab'] ?? false), 'post' => self::post($line, $quote->vatRateOf($line)),
            ];
        }

        return [
            'id' => $quote->id, 'number' => $quote->number, 'status' => $quote->status, 'title' => $quote->title,
            'owner_id' => $quote->owner_id, 'customer_id' => $quote->customer_id, 'customer' => $customer,
            'plan_id' => $quote->plan_id, 'plan_title' => $quote->plan_title, 'internal_note' => $quote->internal_note, 'lines' => $lines, 'job' => $this->job($quote),
            'workshop_minutes' => InstallationInput::block($quote->installation ?? [])['workshop_minutes_hundredths'],
        ];
    }

    /**
     * The post behind a line as the work order takes it over: hours, situation, and what stands behind the amount.
     *
     * @return QuotePost|null
     */
    private static function post(QuoteLine $line, int $vatRate): ?array
    {
        $raw = $line->installation['post'] ?? null;
        if (! is_array($raw)) {
            return null;
        }
        $post = InstallationInput::post($raw);
        $calc = $line->installation['calc'] ?? [];
        $materials = [];
        $costs = [];
        $work = [];
        foreach ($post['parts'] as $part) {
            if ($part['kind'] === 'artikel') {
                $materials[] = array_intersect_key($part, ['article_id' => true, 'code' => true, 'description' => true, 'quantity_hundredths' => true, 'unit' => true, 'note' => true, 'prefab' => true]);
            } elseif ($part['kind'] === 'kosten') {
                $costs[] = ['description' => $part['description'], 'quantity_hundredths' => $part['quantity_hundredths'], 'unit_price_cents' => $part['unit_price_cents'], 'vat_rate' => $vatRate];
            } else {
                $work[] = $part['note'] === null ? $part['description'] : $part['description'].': '.$part['note'];
            }
        }

        return [
            'id' => $line->line_key, 'kind' => $post['kind'], 'situation' => InstallationInput::SITUATIONS[$post['situation'] ?? ''] ?? '', 'situation_text' => $post['situation_text'] ?? '',
            'normal_minutes' => $calc['normal_minutes_hundredths'] ?? 0, 'expected_minutes' => $calc['expected_minutes_hundredths'] ?? 0, 'reason' => $post['reason'] ?? '',
            'materials' => $materials, 'costs' => $costs, 'work' => $work,
        ];
    }

    /**
     * Travel per day and the crew of the job, with the days it was planned to take.
     *
     * @return QuoteJob|null
     */
    private function job(Quote $quote): ?array
    {
        $travel = InstallationCalculator::travelOf($quote->installation);
        if ($quote->installation === null || $travel === null) {
            return null;
        }
        $settings = $this->settings->get();
        $minutes = $travel['minutes_hundredths'] ?? 0;
        $crew = InstallationInput::block($quote->installation)['own_crew'];
        $dayMinutes = TravelCosts::workMinutes($settings['day_hours_hundredths'] * 60, $minutes, $settings['travel_in_day']);
        $planning = InstallationCalculator::planningOf($quote->installation);
        $days = $planning['days'] ?? 1;
        if ($crew['helpers'] !== [] || $crew['companies'] !== []) {
            // The crew decides how many days the work on site takes; only the days are used, so no rates.
            $withCrew = CrewCosts::of($crew, $planning['onsite_minutes_hundredths'] ?? 0, $dayMinutes, $settings['installers_per_van'], 0, 0, 0, 0)['days'];
            $days = $withCrew > 0 ? $withCrew : $days;
        }
        $days = max(1, min(20, $days));
        $members = [];
        foreach ($crew['helpers'] as $helper) {
            $members[] = [
                'id' => $helper['key'], 'kind' => 'hulp', 'name' => $helper['name'], 'days' => range(1, $days), 'tempo_pct' => $helper['tempo_pct'], 'cost_rate_cents' => $helper['cost_rate_cents'],
                ...($helper['days'] === null || $helper['days'] >= $days ? [] : ['days' => $helper['days'] === 0 ? [] : range(1, $helper['days'])]),
            ];
        }
        foreach ($crew['companies'] as $company) {
            $members[] = [
                'id' => $company['key'], 'kind' => 'bedrijf', 'name' => $company['name'], 'hours_hundredths' => $company['hours_hundredths'],
                'hired_cents' => $company['travel_cents'] + ($company['hourly'] ? Money::mulDiv($company['hours_hundredths'], $company['amount_cents'], 100) : $company['amount_cents']),
            ];
        }

        return ['days' => $days, 'crew' => $members, 'travel' => [
            'km_hundredths' => $travel['km_hundredths'] ?? 0, 'minutes_hundredths' => $minutes, 'per_van' => $settings['installers_per_van'], 'km_rate_cents' => $travel['km_rate_cents'] ?? 0,
            'day_minutes_hundredths' => $dayMinutes, 'installers' => $planning['installers'] ?? 1,
        ]];
    }

    public function finalInvoiceDraft(string $quoteId): ?array
    {
        return $this->invoicer->finalInvoiceDraft($quoteId);
    }

    public function forCosting(array $quoteIds): array
    {
        if ($quoteIds === []) {
            return [];
        }
        $ordered = array_flip($this->orders->withLiveOrder($quoteIds));
        $converted = $ordered === [] ? [] : $this->orders->converted(...array_keys($ordered));
        $out = [];
        foreach (Quote::query()->select(Quote::COLUMNS)->with('lines')->whereIn('id', $quoteIds)->whereNull('deleted_at')->get() as $quote) {
            // Next to a sales order only the labour is left, without the discount: the rest is cost and revenue of that order (as in QuoteInvoicer).
            $withOrder = isset($ordered[$quote->id]);
            $lines = [];
            foreach ($quote->lines as $line) {
                if ($line->counts() && (! $withOrder || in_array($line->section, ['arbeid', 'post'], true))) {
                    $lines[] = [
                        'key' => $line->line_key, 'section' => $line->section, 'description' => $line->description, 'unit' => $line->unit, 'quantity_hundredths' => $line->quantity_hundredths,
                        // The price stands for the cost of the line; its share of the travel costs is not in it, travel is costed on its own.
                        'unit_price_cents' => LineDiscount::netUnitCents($line->basePriceCents(), $line->discount_type, $line->discount_bp, $line->discount_cents),
                    ];
                }
            }
            $out[$quote->id] = ['lines' => $lines, 'agreed' => QuoteInvoicer::agreed($quote, $withOrder, $converted)];
        }

        return $out;
    }
}
