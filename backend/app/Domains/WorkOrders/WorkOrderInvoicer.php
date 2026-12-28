<?php

namespace App\Domains\WorkOrders;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\InvoiceBook;
use App\Domains\Invoices\InvoiceLine;
use App\Domains\Invoices\InvoiceMath;
use App\Domains\Invoices\InvoiceRefused;
use App\Domains\Invoices\InvoiceSettings;
use App\Domains\Klanten\CustomerDirectory;
use App\Domains\Quotes\Instalments\InstalmentPlans;
use App\Domains\Quotes\QuoteRefused;
use App\Domains\Quotes\QuoteSettings;
use App\Domains\Settings\Modules;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The invoice of a work order (ADR 0080, 0170), through the invoice service of ADR 0050 (InvoiceBook::create with
 * `links`): the agreement plus the approved Meerwerk, each exactly once.
 * - with an accepted quote: the final invoice of the quote; with a sales order that handed its material over: the
 *   invoice of that order, plus planned lines the office added, hours and other costs;
 * - on its own: the registered material (else the planned material; minus the returns when only returns are registered), the
 *   booked hours without the Meerwerk hours in them, rounded up to a quarter (else the hours of the steps), at the hourly
 *   rate, and the other costs.
 * Registered material outside the agreement is not billed by itself: that is Meerwerk. Meerwerk that is approved after
 * the invoice was made gets an invoice of its own (source `meerwerk`). Always a draft: the office checks it. The
 * nacalculatie is never read here.
 *
 * @phpstan-import-type Draft from InvoiceBook
 * @phpstan-import-type DraftLine from InvoiceBook
 * @phpstan-import-type CostingQuote from QuoteSource
 * @phpstan-import-type OrderableArticle from ArticleDirectory
 *
 * @phpstan-type OwnMaterial array{article_id: string|null, code: string, description: string, unit: string, quantity_hundredths: int, unit_price_cents: int|null, vat_rate: int|null}
 * @phpstan-type Later array{hours_hundredths: int, materials: int, extra_hours_hundredths: int}
 * @phpstan-type MaterialRow array{work_order_id: string, planned: bool, key: string, article_id: string|null, code: string, description: string, unit: string, quantity_hundredths: int, unit_price_cents: int|null, vat_rate: int|null}
 * @phpstan-type Catalogue array{ids: array<string, OrderableArticle>, codes: array<string, OrderableArticle>}
 */
final class WorkOrderInvoicer
{
    public function __construct(
        private readonly InvoiceBook $invoices,
        private readonly QuoteSource $quotes,
        private readonly OrderSource $orders,
        private readonly WorkOrderExtras $extras,
        private readonly WorkLog $log,
        private readonly ArticleDirectory $articles,
        private readonly CustomerDirectory $customers,
        private readonly QuoteSettings $quoting,
        private readonly Modules $modules,
        private readonly InvoiceSettings $invoiceSettings,
        private readonly WorkOrderArticles $lookup,
    ) {}

    /**
     * Makes the draft invoice. When the work order already has one, only approved Meerwerk that is not billed yet makes
     * another; without that it is refused.
     *
     * @param  list<string>|null  $only  the Meerwerk lines for that extra invoice; null is every approved one
     * @return array{invoice_id: string, warnings: list<string>}
     *
     * @throws WorkOrderRefused|InvoiceRefused|QuoteRefused
     */
    public function invoice(WorkOrder $workOrder, ?User $actor, bool $skipEmpty = false, ?array $only = null): array
    {
        return DB::transaction(function () use ($workOrder, $actor, $skipEmpty, $only): array {
            // The row as it is now, locked: cancelling or deleting at the same moment gives the material back to its order.
            $workOrder = WorkOrder::query()->select(WorkOrder::COLUMNS)->whereKey($workOrder->id)->whereNull('deleted_at')->lockForUpdate()->first() ?? throw WorkOrderRefused::because('not_found');
            if ($workOrder->status === WorkOrder::CANCELLED) {
                throw WorkOrderRefused::because('cancelled');
            }
            $extras = $this->extras->unbilled($workOrder->id);
            $warnings = [];
            $main = self::main($workOrder)->orderByDesc('created_at')->first();
            if ($main !== null) {
                $extras = $only === null ? $extras : array_values(array_filter($extras, static fn (WorkOrderExtra $extra): bool => in_array($extra->id, $only, true)));
                if ($extras === []) {
                    throw WorkOrderRefused::because('already_invoiced');
                }
                $open = self::openSupplement($workOrder, count($extras));
                if ($open !== null) {
                    $this->invoices->addLines($open, self::inMode(array_slice(self::extraLines($extras), 1), $open->prices_incl));
                    self::markBilled($extras, $open->id);

                    return ['invoice_id' => $open->id, 'warnings' => []];
                }
                $draft = self::supplement($main, $extras);
                $links = ['source' => 'meerwerk', 'work_order_id' => $workOrder->id];
            } else {
                $draft = $this->draft($workOrder, $extras, $warnings);
                $links = ['source' => 'werkorder', 'work_order_id' => $workOrder->id, 'quote_id' => $workOrder->quote_id];
            }
            $reference = trim((string) ($draft['reference'] ?? ''));
            $draft['reference'] = mb_substr($reference !== '' ? $reference.' · '.$workOrder->number : 'Werkorder '.$workOrder->number, 0, 200);
            if (($draft['lines'] ?? []) === [] && $skipEmpty) {
                throw WorkOrderRefused::because('nothing_to_invoice');
            }
            if (($draft['lines'] ?? []) === []) {
                $warnings[] = 'Op deze werkorder is niets geboekt: vul de regels zelf in.';
            }
            if ($this->extras->hasOpen($workOrder->id)) {
                $warnings[] = 'Er is nog meerwerk waar niet over beslist is; dat staat niet op deze factuur.';
            }
            $invoice = $this->invoices->create($draft, $links, $actor?->id);
            self::markBilled($extras, $invoice->id);

            return ['invoice_id' => $invoice->id, 'warnings' => $warnings];
        });
    }

    /**
     * The Meerwerk draft that is still open, locked: lines approved one after the other come together on it. Not one with a
     * discount of the office (that would be taken from the new lines too) or without room for the lines.
     */
    private static function openSupplement(WorkOrder $workOrder, int $lines): ?Invoice
    {
        $open = Invoice::query()->select(Invoice::COLUMNS)->where('work_order_id', $workOrder->id)->where('kind', Invoice::INVOICE)->where('source', 'meerwerk')
            ->where('status', Invoice::DRAFT)->where('discount_bp', 0)->where('discount_cents', 0)->orderByDesc('created_at')->lockForUpdate()->first();

        return $open === null || InvoiceLine::query()->where('invoice_id', $open->id)->count() + $lines > InvoiceBook::MAX_LINES ? null : $open;
    }

    /**
     * @param  list<WorkOrderExtra>  $extras
     */
    private static function markBilled(array $extras, string $invoiceId): void
    {
        WorkOrderExtra::query()->whereIn('id', array_map(static fn (WorkOrderExtra $extra): string => $extra->id, $extras))->update(['invoice_id' => $invoiceId]);
    }

    /**
     * After Gereed, and after a decision on Meerwerk of a finished work order: a draft invoice when the module Facturen is on, the setting
     * "conceptfactuur bij Gereed" is on (default), the work order has none yet, no Meerwerk waits for a decision and
     * something is booked. Not while the payment plan of the quote asks its last part at a later moment. Never refuses.
     */
    public function draftOnDone(WorkOrder $workOrder, ?User $actor): ?string
    {
        if (! $this->modules->isOn('facturen') || ! $this->invoiceSettings->get()['draft_on_done'] || self::invoiced($workOrder) || $this->extras->hasOpen($workOrder->id)
            || ($workOrder->quote_id !== null && InstalmentPlans::finalWaits($workOrder->quote_id))) {
            return null;
        }

        return $this->quietly($workOrder, $actor);
    }

    /**
     * After a decision on Meerwerk: the lines approved in it get their own draft at once when the work order was invoiced
     * before (another line may still wait for its quantity and price); a finished work order that waited for the decision
     * gets its invoice.
     *
     * @param  list<string>  $approved  the lines approved in this decision
     */
    public function draftAfterDecision(WorkOrder $workOrder, ?User $actor, array $approved): ?string
    {
        if (! self::invoiced($workOrder)) {
            return $workOrder->status === WorkOrder::DONE ? $this->draftOnDone($workOrder, $actor) : null;
        }

        return $approved !== [] && $this->modules->isOn('facturen') ? $this->quietly($workOrder, $actor, $approved) : null;
    }

    /**
     * Whether the work order has its invoice: one that still counts (not credited, not a deposit, not only Meerwerk).
     */
    public static function invoiced(WorkOrder $workOrder): bool
    {
        return self::main($workOrder)->exists();
    }

    /**
     * The invoices that bill the agreement: made on the work order, or on its quote.
     *
     * @return Builder<Invoice>
     */
    private static function main(WorkOrder $workOrder): Builder
    {
        return Invoice::query()->select(Invoice::COLUMNS)->where('kind', Invoice::INVOICE)->where('source', '<>', 'meerwerk')->whereNull('credited_at')->whereNull('deposit')
            ->where(static fn (Builder $query): Builder => $query->where('work_order_id', $workOrder->id)
                ->when($workOrder->quote_id !== null, static fn (Builder $either): Builder => $either->orWhere('quote_id', $workOrder->quote_id)));
    }

    /**
     * Whether any invoice of the work order still counts, also one with only Meerwerk.
     */
    public function hasInvoice(string $workOrderId): bool
    {
        return Invoice::query()->where('work_order_id', $workOrderId)->where('kind', Invoice::INVOICE)
            ->whereNull('credited_at')->whereNull('deposit')->exists();
    }

    /**
     * What the invoice of each work order will be excl. VAT, deposits included, while there is none yet: the expected revenue.
     * The same agreement as draft(), with a fixed number of queries and without locks or refusals: also a quote that cannot
     * be invoiced now says what it brings in.
     *
     * @param  list<WorkOrder>  $workOrders
     * @param  array<string, list<WorkOrderExtra>>  $extras  approved Meerwerk per work order
     * @param  array<string, CostingQuote>  $quotes
     * @return array<string, int>
     */
    public function expectedCents(array $workOrders, array $extras, array $quotes): array
    {
        $agreed = [];
        $own = [];
        foreach ($workOrders as $workOrder) {
            $quote = $quotes[$workOrder->quote_id ?? ''] ?? null;
            if ($quote !== null) {
                $agreed[$workOrder->id] = $quote['agreed'];
            } elseif (($workOrder->data['posts'] ?? []) !== []) {
                // Its quote is gone, and what is behind the posts is never billed: only the Meerwerk is left.
                $agreed[$workOrder->id] = [];
            } else {
                $own[] = $workOrder;
            }
        }
        $orders = $this->orders->agreed(array_values(array_filter(array_map(static fn (WorkOrder $workOrder): ?string => $workOrder->order_material ? $workOrder->web_order_id : null, $own))));
        $withOrder = [];
        foreach ($own as $workOrder) {
            $order = $workOrder->order_material ? $orders[$workOrder->web_order_id ?? ''] ?? null : null;
            $withOrder[$workOrder->id] = $order !== null;
            $agreed[$workOrder->id] = $order ?? [];
        }
        $warnings = [];
        $ownLines = $this->ownLines($own, $withOrder, $warnings);
        $out = [];
        foreach ($agreed as $id => $draft) {
            $draft = self::composed($draft, $ownLines[$id] ?? [], $extras[$id] ?? []);
            $out[$id] = InvoiceMath::totals(
                array_map(static fn (array $line): array => ['revenue_group' => 'producten', ...$line], $draft['lines'] ?? []), $draft['prices_incl'] ?? false,
                ($draft['discount_type'] ?? 'pct') === 'amount' ? 'amount' : 'pct', $draft['discount_bp'] ?? 0, $draft['discount_cents'] ?? 0, $draft['vat_reverse_charge'] ?? false,
            )['excl_cents'];
        }

        return $out;
    }

    /**
     * The invoices of a work order for the screen, newest first, with what was booked after the invoice was made.
     *
     * @return list<array{id: string, number: string|null, status: string, kind: string, total_cents: int, credited: bool, later: Later|null}>
     */
    public function forWorkOrder(WorkOrder $workOrder): array
    {
        $rows = [];
        foreach (Invoice::query()->select(['id', 'number', 'status', 'kind', 'source', 'total_cents', 'credited_at', 'created_at'])
            ->where('work_order_id', $workOrder->id)->orderByDesc('created_at')->limit(50)->get() as $invoice) {
            $rows[] = [
                'id' => $invoice->id, 'number' => $invoice->number, 'status' => $invoice->status, 'kind' => $invoice->kind,
                'total_cents' => (int) $invoice->total_cents, 'credited' => $invoice->credited_at !== null,
                'later' => $workOrder->quote_id === null && $invoice->source === 'werkorder' && $invoice->kind === Invoice::INVOICE && $invoice->credited_at === null ? self::later($workOrder, $invoice) : null,
            ];
        }

        return $rows;
    }

    /**
     * What was booked or changed after this invoice of booked hours and material was made (null: nothing). A draft is never
     * changed silently: the office deletes it and makes it again. Meerwerk hours that were added later may be in the hours that are billed already.
     *
     * @return Later|null
     */
    private static function later(WorkOrder $workOrder, Invoice $invoice): ?array
    {
        $since = $invoice->created_at;
        $draft = $invoice->status === Invoice::DRAFT;
        $minutes = $draft ? (int) WorkOrderHour::query()->where('work_order_id', $workOrder->id)->where('updated_at', '>', $since)->sum('minutes') : 0;
        // With the order on the invoice, registered material is not on it.
        $materials = $draft && ! $workOrder->order_material ? WorkOrderMaterial::query()->where('work_order_id', $workOrder->id)->where('updated_at', '>', $since)->count() : 0;
        $extra = WorkOrderHour::query()->where('work_order_id', $workOrder->id)->where('created_at', '<=', $since)->exists()
            ? (int) WorkOrderExtra::query()->where('work_order_id', $workOrder->id)->where('kind', WorkOrderExtra::HOURS)->where('created_at', '>', $since)->sum('quantity_hundredths') : 0;

        return $minutes === 0 && $materials === 0 && $extra === 0 ? null : ['hours_hundredths' => intdiv($minutes * 100 + 30, 60), 'materials' => $materials, 'extra_hours_hundredths' => $extra];
    }

    /**
     * @param  list<string>|null  $only
     */
    private function quietly(WorkOrder $workOrder, ?User $actor, ?array $only = null): ?string
    {
        try {
            return $this->invoice($workOrder, $actor, true, $only)['invoice_id'];
        } catch (WorkOrderRefused|InvoiceRefused|QuoteRefused) {
            return null;
        }
    }

    /**
     * The agreement plus the given Meerwerk.
     *
     * @param  list<WorkOrderExtra>  $extras
     * @param  list<string>  $warnings
     * @return Draft
     *
     * @throws QuoteRefused|InvoiceRefused|WorkOrderRefused
     */
    private function draft(WorkOrder $workOrder, array $extras, array &$warnings): array
    {
        $fromQuote = $workOrder->quote_id === null ? null : $this->quotes->finalInvoiceDraft($workOrder->quote_id);
        if ($fromQuote === null && ($workOrder->data['posts'] ?? []) !== []) {
            // The customer agreed on posts: what is behind them (material, hours, costs) is never on the invoice (ADR 0172).
            throw WorkOrderRefused::because('posts_without_quote');
        }
        $fromOrder = $fromQuote === null && $workOrder->order_material && $workOrder->web_order_id !== null ? $this->orders->invoiceDraft($workOrder->web_order_id) : null;
        $draft = $fromQuote['draft'] ?? $fromOrder ?? $this->customerOf($workOrder);
        $own = $fromQuote !== null ? [] : $this->ownLines([$workOrder], [$workOrder->id => $fromOrder !== null], $warnings)[$workOrder->id];

        return self::composed($draft, $own, $extras);
    }

    /**
     * The agreement, the lines of the work order itself and the Meerwerk as one draft.
     *
     * @param  Draft  $draft
     * @param  list<DraftLine>  $own
     * @param  list<WorkOrderExtra>  $extras
     * @return Draft
     */
    private static function composed(array $draft, array $own, array $extras): array
    {
        $added = [...$own, ...self::extraLines($extras)];
        if ($extras !== []) {
            $draft = self::discountAsLines($draft);
        }
        $draft['lines'] = [...($draft['lines'] ?? []), ...self::inMode($added, (bool) ($draft['prices_incl'] ?? false))];

        return $draft;
    }

    /**
     * The discount of the agreement as lines of its own, one per revenue group and VAT rate: a discount on the whole invoice
     * would also be taken from the Meerwerk, or be spread over its VAT rate.
     *
     * @param  Draft  $draft
     * @return Draft
     */
    private static function discountAsLines(array $draft): array
    {
        $isDeposit = static fn (array $line): bool => ($line['is_deposit'] ?? false) === true;
        $regular = array_values(array_filter($draft['lines'] ?? [], static fn (array $line): bool => ! $isDeposit($line)));
        $type = ($draft['discount_type'] ?? 'pct') === 'amount' ? 'amount' : 'pct';
        $basisPoints = $draft['discount_bp'] ?? 0;
        $math = array_map(static fn (array $line): array => ['revenue_group' => 'producten', ...$line], $regular);
        // Not as prices including VAT: the shares are in the price mode of the lines themselves.
        $before = InvoiceMath::totals($math, false)['categories'];
        $after = InvoiceMath::totals($math, false, $type, $basisPoints, $draft['discount_cents'] ?? 0)['categories'];
        $english = ($draft['language'] ?? 'nl') === 'en';
        $label = ($english ? 'Discount' : 'Korting').($type === 'pct' ? ' '.rtrim(rtrim(number_format($basisPoints / 100, 2, ',', ''), '0'), ',').'%' : '');
        $note = trim((string) ($draft['discount_note'] ?? ''));
        $label .= $note === '' ? '' : ' ('.$note.')';
        $rates = count(array_unique(array_column($before, 'rate')));
        // With reverse charge the invoice is at 0%, but its lines remember their real rate: say which lines the discount is on.
        $suffix = ($draft['vat_reverse_charge'] ?? false) ? ($english ? ', items normally at %d%% VAT' : ', artikelen met normaal %d%% btw') : ($english ? ', %d%% VAT' : ', %d%% btw');
        $discounts = [];
        foreach ($before as $index => $category) {
            $share = $category['excl_cents'] - $after[$index]['excl_cents'];
            if ($share !== 0) {
                $discounts[] = [
                    'description' => $label.($rates > 1 ? sprintf($suffix, $category['rate']) : ''),
                    'quantity_hundredths' => 100, 'unit_price_cents' => -$share, 'vat_rate' => $category['rate'], 'revenue_group' => $category['group'],
                ];
            }
        }
        $deposits = array_values(array_filter($draft['lines'] ?? [], $isDeposit));

        return [...$draft, 'discount_type' => 'pct', 'discount_bp' => 0, 'discount_cents' => 0, 'discount_note' => null, 'lines' => [...$regular, ...$discounts, ...$deposits]];
    }

    /**
     * Only Meerwerk, for the customer of the invoice there is already.
     *
     * @param  list<WorkOrderExtra>  $extras
     * @return Draft
     */
    private static function supplement(Invoice $main, array $extras): array
    {
        return [
            'customer_id' => $main->customer_id, 'payment_days' => $main->payment_days, 'language' => $main->language, 'customer' => $main->customer,
            'prices_incl' => $main->prices_incl, 'vat_reverse_charge' => $main->vat_reverse_charge, 'reference' => 'Meerwerk',
            'lines' => self::inMode(self::extraLines($extras), $main->prices_incl),
        ];
    }

    /**
     * The Meerwerk lines under a heading (a line without quantity and price).
     *
     * @param  list<WorkOrderExtra>  $extras
     * @return list<DraftLine>
     */
    private static function extraLines(array $extras): array
    {
        if ($extras === []) {
            return [];
        }
        $lines = [['description' => 'Meerwerk', 'quantity_hundredths' => 0, 'unit_price_cents' => 0, 'vat_rate' => $extras[0]->vat_rate, 'revenue_group' => $extras[0]->kind === WorkOrderExtra::HOURS ? 'arbeid' : 'producten']];
        foreach ($extras as $extra) {
            $lines[] = [
                'article_id' => $extra->article_id, 'code' => $extra->code !== '' ? $extra->code : null, 'description' => $extra->description,
                'quantity_hundredths' => $extra->quantity_hundredths, 'unit' => $extra->unit !== '' ? $extra->unit : null,
                'unit_price_cents' => $extra->unit_price_cents ?? 0, 'vat_rate' => $extra->vat_rate,
                'revenue_group' => $extra->kind === WorkOrderExtra::HOURS ? 'arbeid' : 'producten',
            ];
        }

        return $lines;
    }

    /**
     * Lines priced excl. VAT in the price mode of the invoice.
     *
     * @param  list<DraftLine>  $lines
     * @return list<DraftLine>
     */
    private static function inMode(array $lines, bool $pricesIncl): array
    {
        return $pricesIncl
            ? array_map(static fn (array $line): array => ['unit_price_cents' => Money::incl($line['unit_price_cents'], $line['vat_rate'])] + $line, $lines)
            : $lines;
    }

    /**
     * What each work order itself adds: material, hours and other costs, with one set of queries for all of them.
     *
     * @param  list<WorkOrder>  $workOrders
     * @param  array<string, bool>  $withOrder  per work order whether its sales order is billed with it
     * @param  list<string>  $warnings
     * @return array<string, list<DraftLine>>
     */
    private function ownLines(array $workOrders, array $withOrder, array &$warnings): array
    {
        if ($workOrders === []) {
            return [];
        }
        $logged = $this->log->forWorkOrders(array_map(static fn (WorkOrder $workOrder): string => $workOrder->id, $workOrders));
        // What a sales order next to the work order delivers is on the invoice of that order.
        $delivered = $this->orders->delivered(array_values(array_filter($workOrders, static fn (WorkOrder $workOrder): bool => ! $withOrder[$workOrder->id] && $logged[$workOrder->id]['materials'] !== [])));
        $rows = [];
        foreach ($workOrders as $workOrder) {
            array_push($rows, ...self::materialRows($workOrder, $withOrder[$workOrder->id], $logged[$workOrder->id]['materials']));
        }
        // One key per article, also when it got another number between planning and registering.
        $found = $this->lookup->of($rows);
        $registered = $planned = [];
        foreach ($rows as $index => $row) {
            $article = $found[$index] ?? null;
            $row['key'] = $article !== null && ! $article['is_group'] ? $article['id'] : mb_strtoupper($row['code'] !== '' ? $row['code'] : $row['description']);
            $row['planned'] ? $planned[$row['work_order_id']][] = $row : $registered[$row['work_order_id']][] = $row;
        }
        $extraHours = WorkOrderExtra::query()->select(['work_order_id', 'kind', 'quantity_hundredths'])->whereIn('work_order_id', array_keys($logged))->get()->groupBy('work_order_id');
        $materials = [];
        foreach ($workOrders as $workOrder) {
            $materials[$workOrder->id] = self::ownMaterials($registered[$workOrder->id] ?? [], $planned[$workOrder->id] ?? [], $delivered[$workOrder->id] ?? []);
        }
        $articles = $this->catalogue(array_merge(...array_values($materials)));
        $lines = [];
        foreach ($workOrders as $workOrder) {
            $lines[$workOrder->id] = [...self::priced($materials[$workOrder->id], $articles, $warnings), ...$this->hoursAndCosts($workOrder, $logged[$workOrder->id]['hours'], WorkOrderExtra::hours($extraHours->get($workOrder->id) ?? []), $warnings)];
        }

        return $lines;
    }

    /**
     * The registered and planned material lines that this work order may bill: next to a sales order only the planned lines the
     * order does not have.
     *
     * @param  list<WorkOrderMaterial>  $logged
     * @return list<MaterialRow>
     */
    private static function materialRows(WorkOrder $workOrder, bool $withOrder, array $logged): array
    {
        $rows = [];
        foreach ($withOrder ? [] : $logged as $material) {
            $rows[] = ['work_order_id' => $workOrder->id, 'planned' => false, 'key' => '', 'article_id' => $material->article_id, 'code' => $material->code, 'description' => $material->description, 'unit' => $material->unit,
                'quantity_hundredths' => $material->quantity_hundredths, 'unit_price_cents' => $material->unit_price_cents, 'vat_rate' => $material->vat_rate];
        }
        foreach (WorkOrderData::clean($workOrder->data)['materials'] as $material) {
            if ($material['quantity_hundredths'] > 0 && ! ($withOrder && $material['from_order'])) {
                $rows[] = ['work_order_id' => $workOrder->id, 'planned' => true, 'key' => '', 'article_id' => $material['article_id'], 'code' => $material['code'], 'description' => $material['description'], 'unit' => $material['unit'],
                    'quantity_hundredths' => $material['quantity_hundredths'], 'unit_price_cents' => $material['unit_price_cents'], 'vat_rate' => $material['vat_rate']];
            }
        }

        return $rows;
    }

    /**
     * Per article what is registered, else what is planned; with only returns registered the planned quantity minus those.
     *
     * @param  list<MaterialRow>  $registered
     * @param  list<MaterialRow>  $planned
     * @param  array<string, int>  $delivered  article id => hundredths
     * @return list<OwnMaterial>
     */
    private static function ownMaterials(array $registered, array $planned, array $delivered): array
    {
        $merged = self::merge($registered);
        $returned = array_filter($merged, static fn (array $material): bool => $material['quantity_hundredths'] < 0);
        $merged = array_diff_key($merged, $returned);
        // Registered material replaces what was planned, also when the sales order turns out to deliver all of it.
        $replaced = $merged;
        foreach ($merged as $key => $material) {
            $left = $material['quantity_hundredths'] - ($delivered[(string) $material['article_id']] ?? 0);
            if ($left > 0) {
                $merged[$key]['quantity_hundredths'] = $left;
            } elseif ($material['quantity_hundredths'] > 0) {
                unset($merged[$key]);
            }
        }
        foreach (self::merge($planned) as $key => $material) {
            $material['quantity_hundredths'] += $returned[$key]['quantity_hundredths'] ?? 0;
            if (isset($merged[$key])) {
                $merged[$key]['unit_price_cents'] ??= $material['unit_price_cents'];
                $merged[$key]['vat_rate'] ??= $material['vat_rate'];
            } elseif (! isset($replaced[$key])) {
                $merged[$key] = $material;
            }
        }

        return array_values(array_filter($merged, static fn (array $material): bool => $material['quantity_hundredths'] > 0));
    }

    /**
     * The booked hours without the Meerwerk hours in them, rounded up to a quarter (else those of the steps), and the other costs.
     *
     * @param  list<WorkOrderHour>  $hours
     * @param  int  $extraHundredths  Meerwerk hours, billed (or not) on their own line
     * @param  list<string>  $warnings
     * @return list<DraftLine>
     */
    private function hoursAndCosts(WorkOrder $workOrder, array $hours, int $extraHundredths, array &$warnings): array
    {
        $data = WorkOrderData::clean($workOrder->data);
        $lines = [];
        $minutes = array_sum(array_map(static fn (WorkOrderHour $hour): int => $hour->minutes, $hours));
        $hundredths = $minutes > 0
            ? max(0, (int) (ceil($minutes / 15) * 25) - $extraHundredths)
            : (int) round(array_sum(array_map(
                static fn (array $step): float => $step['actual_hours'] ?? $step['hours'],
                $data['steps'],
            )) * 100);
        if ($hundredths > 0) {
            $rate = $this->hourlyRateCents();
            if ($rate === 0) {
                $warnings[] = 'Geen uurtarief in het bedrijfsprofiel: vul het tarief op de factuur in.';
            }
            $lines[] = [
                'description' => $minutes > 0 ? 'Arbeid (geboekte uren)' : 'Arbeid', 'quantity_hundredths' => $hundredths, 'unit' => 'uur',
                'unit_price_cents' => $rate, 'vat_rate' => 21, 'revenue_group' => 'arbeid',
            ];
        }
        foreach ($data['other_costs'] as $cost) {
            if ($cost['description'] !== '' && $cost['quantity_hundredths'] > 0) {
                $lines[] = ['description' => $cost['description'], 'quantity_hundredths' => $cost['quantity_hundredths'], 'unit_price_cents' => $cost['unit_price_cents'], 'vat_rate' => $cost['vat_rate'], 'revenue_group' => 'overig'];
            }
        }

        return $lines;
    }

    /**
     * Material lines joined on their key, quantities added up, the first own price kept.
     *
     * @param  list<MaterialRow>  $materials
     * @return array<string, OwnMaterial>
     */
    private static function merge(array $materials): array
    {
        $merged = [];
        foreach ($materials as $material) {
            $key = $material['key'];
            $merged[$key] ??= ['article_id' => $material['article_id'], 'code' => $material['code'], 'description' => $material['description'], 'unit' => $material['unit'], 'quantity_hundredths' => 0, 'unit_price_cents' => null, 'vat_rate' => null];
            $merged[$key]['quantity_hundredths'] += $material['quantity_hundredths'];
            $merged[$key]['unit_price_cents'] ??= $material['unit_price_cents'];
            $merged[$key]['vat_rate'] ??= $material['vat_rate'];
        }

        return $merged;
    }

    /**
     * The head of an invoice for the customer of the work order.
     *
     * @return Draft
     */
    private function customerOf(WorkOrder $workOrder): array
    {
        $profile = $workOrder->customer_id === null ? null : $this->customers->invoiceProfile($workOrder->customer_id);
        $customer = $workOrder->customer;

        return [
            'customer_id' => $profile === null ? null : $workOrder->customer_id,
            'payment_days' => $profile['payment_days'] ?? null,
            'language' => $profile['language'] ?? 'nl',
            'customer' => [
                'name' => ($customer['name'] ?? '') !== '' ? $customer['name'] : ($profile['company_name'] ?? $profile['name'] ?? null),
                'contact' => $customer['contact'] ?? null,
                'address' => ($customer['address'] ?? '') !== '' ? $customer['address'] : ($profile['address'] ?? null),
                'email' => ($customer['email'] ?? '') !== '' ? $customer['email'] : ($profile['email'] ?? null),
                'phone' => ($customer['phone'] ?? '') !== '' ? $customer['phone'] : ($profile['phone'] ?? null),
                'vat_number' => $profile['vat_number'] ?? null,
            ],
        ];
    }

    /**
     * The articles of these materials that can be sold, by id and by code.
     *
     * @param  list<OwnMaterial>  $materials
     * @return Catalogue
     */
    private function catalogue(array $materials): array
    {
        $ids = array_values(array_unique(array_filter(array_column($materials, 'article_id'))));
        $codes = array_values(array_unique(array_filter(array_column($materials, 'code'))));
        $byCode = [];
        foreach ($this->articles->orderable(null, $codes) as $article) {
            $byCode[mb_strtoupper($article['code'])] = $article;
        }

        return ['ids' => array_column($this->articles->orderable($ids), null, 'id'), 'codes' => $byCode];
    }

    /**
     * Material lines with their own price, else the sale price of the article (excl. VAT); an unknown price stays 0 with a warning.
     *
     * @param  list<OwnMaterial>  $materials
     * @param  Catalogue  $articles
     * @param  list<string>  $warnings
     * @return list<DraftLine>
     */
    private static function priced(array $materials, array $articles, array &$warnings): array
    {
        $lines = [];
        foreach ($materials as $material) {
            $article = ($material['article_id'] !== null ? $articles['ids'][$material['article_id']] ?? null : null) ?? $articles['codes'][mb_strtoupper($material['code'])] ?? null;
            if ($article === null && $material['unit_price_cents'] === null) {
                $warnings[] = 'Geen verkoopprijs voor '.($material['code'] !== '' ? $material['code'] : $material['description']).': vul die op de factuur in.';
            }
            $lines[] = [
                'article_id' => $article['id'] ?? $material['article_id'], 'code' => $material['code'] !== '' ? $material['code'] : null,
                'description' => $material['description'] !== '' ? $material['description'] : $material['code'],
                'quantity_hundredths' => $material['quantity_hundredths'], 'unit' => $material['unit'] !== '' ? $material['unit'] : null,
                'unit_price_cents' => $material['unit_price_cents'] ?? $article['sale_price_cents'] ?? 0, 'vat_rate' => $material['vat_rate'] ?? $article['vat_rate'] ?? 21, 'revenue_group' => 'producten',
            ];
        }

        return $lines;
    }

    /**
     * The hourly rate (excl. VAT) in cents from Offertes > Instellingen (setting `quoting`, ADR 0070); the take-over
     * fills it from the old company profile.
     */
    private function hourlyRateCents(): int
    {
        return $this->quoting->get()['hourly_rate_cents'];
    }
}
