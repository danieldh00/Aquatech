<?php

namespace App\Domains\Stock\Freight;

use App\Domains\Stock\CostLayers;
use App\Domains\Stock\Quantity;
use App\Domains\Stock\StockLayer;
use App\Domains\Stock\StockMovement;
use App\Support\Tenancy\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Freight invoices on received goods (ADR 0120, as in the old application, TAK-0018): spread an amount over chosen
 * receipts (stock layers) with FreightAllocation, show that spread first, book it (the invoice, its share per layer and
 * the freight of each layer through CostLayers::setFreight), and list what was booked. Several invoices on one layer
 * add up; an invoice replaces an estimate or a freight amount from a slip. Selling prices do not follow freight.
 *
 * @phpstan-import-type ResolvedRule from FreightRules
 *
 * @phpstan-type PlanLine array{layer_id: string, article_id: string, code: string, name: string, quantity: string, unit_cost_cents: int|null, rule: array<string, mixed>, amount_cents: int}
 * @phpstan-type Plan array{basis: string, warnings: list<string>, lines: list<PlanLine>}
 * @phpstan-type InvoiceInput array{amount_cents: int, carrier: string, invoice_number: string, invoice_date: string, note: string, layer_ids: list<string>}
 */
final class FreightInvoices
{
    public const int MAX_LAYERS = 200;

    public function __construct(
        private readonly Tenancy $tenancy,
        private readonly FreightRules $rules,
        private readonly CostLayers $layers,
    ) {}

    /**
     * How an amount is spread over the given receipts, without writing anything. Refuses (422 on `layer_ids`) a layer
     * that does not exist here or that is not a receipt (a return, count or start has no freight invoice).
     *
     * @param  list<string>  $layerIds
     * @return Plan
     */
    public function plan(array $layerIds, int $amountCents): array
    {
        $layerIds = array_values(array_unique($layerIds));
        $rows = [];
        foreach (DB::table('stock_layers as l')
            ->join('articles as a', fn (JoinClause $join) => $join->on('a.id', '=', 'l.article_id')->on('a.tenant_id', '=', 'l.tenant_id'))
            ->where('l.tenant_id', $this->tenancy->id())->whereIn('l.id', $layerIds)
            ->orderBy('a.code')->orderBy('l.received_at')
            ->get(['l.id', 'l.article_id', 'l.quantity', 'l.unit_cost_cents', 'l.source', 'a.code', 'a.name']) as $row) {
            /** @var object{id: string, article_id: string, quantity: string, unit_cost_cents: int|string|null, source: string, code: string, name: string} $row */
            $rows[] = [
                'id' => $row->id, 'article_id' => $row->article_id, 'quantity' => Quantity::parse($row->quantity),
                'unit_cost_cents' => $row->unit_cost_cents === null ? null : (int) $row->unit_cost_cents,
                'source' => $row->source, 'code' => $row->code, 'name' => $row->name,
            ];
        }
        if (count($rows) !== count($layerIds)) {
            throw ValidationException::withMessages(['layer_ids' => ['Een gekozen ontvangst bestaat niet (meer).']]);
        }
        if (array_filter($rows, static fn (array $row): bool => $row['source'] !== StockMovement::RECEIPT) !== []) {
            throw ValidationException::withMessages(['layer_ids' => ['Vracht hoort bij een ontvangst; een retour, telling of beginstand heeft geen vrachtfactuur.']]);
        }

        $resolved = $this->rules->resolveFor(array_values(array_unique(array_column($rows, 'article_id'))));
        $warnings = [];
        $unknown = [];
        $allocationLines = [];
        foreach ($rows as $index => $row) {
            $rule = $resolved[$row['article_id']] ?? FreightRules::resolve([], ['default_pct_bp' => FreightSetup::DEFAULT_PCT_BP, 'units' => []]);
            $rows[$index]['rule'] = $rule;
            if ($rule['warning'] !== null) {
                $warnings[] = $row['code'].': '.$rule['warning'];
            }
            if ($row['unit_cost_cents'] === null) {
                $unknown[$row['code']] = true;
            }
            $allocationLines[] = [
                'id' => $row['id'], 'quantity' => $row['quantity'], 'unit_cost_cents' => $row['unit_cost_cents'],
                'rule' => ['mode' => $rule['mode'], 'pct_bp' => $rule['pct_bp'], 'per_quantity' => $rule['per_quantity'], 'ldm' => $rule['ldm']],
            ];
        }
        if ($unknown !== []) {
            $warnings[] = 'Zonder inkoopprijs telt de ontvangst niet mee in de verdeling naar inkoopwaarde: '.implode(', ', array_keys($unknown)).'.';
        }
        $allocation = FreightAllocation::allocate($amountCents, $allocationLines);

        $lines = [];
        foreach ($rows as $row) {
            $lines[] = [
                'layer_id' => $row['id'],
                'article_id' => $row['article_id'],
                'code' => $row['code'],
                'name' => $row['name'],
                'quantity' => Quantity::format($row['quantity']),
                'unit_cost_cents' => $row['unit_cost_cents'],
                'rule' => FreightRules::resolvedView($row['rule']),
                'amount_cents' => $allocation['amounts'][$row['id']] ?? 0,
            ];
        }

        return ['basis' => $allocation['basis'], 'warnings' => array_values(array_unique($warnings)), 'lines' => $lines];
    }

    /**
     * Books a freight invoice, all or nothing: the invoice, its share per layer and the new freight of every layer
     * (the sum of all invoices on that layer). Refuses the same invoice number of the same carrier twice (409).
     *
     * @param  InvoiceInput  $input
     * @return array{invoice: FreightInvoice, plan: Plan}
     */
    public function book(array $input, ?string $actorId, string $actorName): array
    {
        return DB::transaction(function () use ($input, $actorId, $actorName): array {
            // Lock the layers first (in a fixed order, so two bookings never wait on each other crosswise): a second
            // invoice on the same layers then reads the sum of the first one only after it has committed.
            $layerIds = array_values(array_unique($input['layer_ids']));
            sort($layerIds);
            StockLayer::query()->whereIn('id', $layerIds)->orderBy('id')->lockForUpdate()->pluck('id');
            $same = FreightInvoice::query()
                ->whereRaw('lower(carrier) = lower(?)', [$input['carrier']])
                ->whereRaw('lower(invoice_number) = lower(?)', [$input['invoice_number']])
                ->lockForUpdate()->exists();
            if ($same) {
                throw new FreightConflict('duplicate_invoice', "Vrachtfactuur {$input['invoice_number']} van deze vervoerder is al geboekt.");
            }
            $plan = $this->plan($input['layer_ids'], $input['amount_cents']);
            $at = CarbonImmutable::now();
            try {
                $invoice = FreightInvoice::query()->create([
                    'invoice_number' => $input['invoice_number'],
                    'carrier' => $input['carrier'],
                    'invoice_date' => $input['invoice_date'],
                    'amount_cents' => $input['amount_cents'],
                    'note' => $input['note'],
                    'created_by' => $actorId,
                    'created_by_name' => mb_substr($actorName, 0, 120),
                    'created_at' => $at,
                ]);
            } catch (UniqueConstraintViolationException) {
                // The same number was booked a moment ago by another request (the unique index decides).
                throw new FreightConflict('duplicate_invoice', "Vrachtfactuur {$input['invoice_number']} van deze vervoerder is al geboekt.");
            }
            foreach ($plan['lines'] as $line) {
                FreightInvoiceLayer::query()->create([
                    'invoice_id' => $invoice->id, 'layer_id' => $line['layer_id'], 'article_id' => $line['article_id'],
                    'amount_cents' => $line['amount_cents'], 'created_at' => $at,
                ]);
            }
            $totals = FreightInvoiceLayer::query()->whereIn('layer_id', array_column($plan['lines'], 'layer_id'))
                ->groupBy('layer_id')->select('layer_id')->selectRaw('sum(amount_cents) as total')->toBase()->get();
            foreach ($totals as $total) {
                /** @var object{layer_id: string, total: string|int} $total */
                $this->layers->setFreight($total->layer_id, (int) $total->total, CostLayers::INVOICE);
            }

            return ['invoice' => $invoice, 'plan' => $plan];
        });
    }

    /**
     * Puts a freight amount from a slip (no invoice yet) on received layers: spread by the rules, source `handmatig`.
     * Runs inside the caller's transaction.
     *
     * @param  list<string>  $layerIds
     * @return Plan
     */
    public function applyManual(array $layerIds, int $amountCents): array
    {
        if ($layerIds === []) {
            throw new FreightConflict('nothing_received', 'Er is niets ontvangen om vracht over te verdelen.');
        }
        $plan = $this->plan($layerIds, $amountCents);
        foreach ($plan['lines'] as $line) {
            $this->layers->setFreight($line['layer_id'], $line['amount_cents'], CostLayers::MANUAL);
        }

        return $plan;
    }

    /**
     * The receipt layers booked with a source (for example `inkoop:IO2026-0001`), oldest first.
     *
     * @return list<string>
     */
    public function layerIdsForSource(string $source): array
    {
        $ids = [];
        foreach (DB::table('stock_layers as l')
            ->join('stock_movements as m', fn (JoinClause $join) => $join->on('m.id', '=', 'l.movement_id')->on('m.tenant_id', '=', 'l.tenant_id'))
            ->where('l.tenant_id', $this->tenancy->id())->where('m.source', $source)->where('l.source', StockMovement::RECEIPT)
            ->orderBy('l.received_at')->orderBy('l.id')->get(['l.id']) as $row) {
            /** @var object{id: string} $row */
            $ids[] = $row->id;
        }

        return $ids;
    }

    /**
     * Freight of the receipts of one source: number of layers, total freight, the sources and the invoice numbers.
     *
     * @return array{layers: int, amount_cents: int, sources: list<string>, invoices: list<string>}
     */
    public function summaryForSource(string $source): array
    {
        $layerIds = $this->layerIdsForSource($source);
        if ($layerIds === []) {
            return ['layers' => 0, 'amount_cents' => 0, 'sources' => [], 'invoices' => []];
        }
        $amount = 0;
        $sources = [];
        foreach (StockLayer::query()->whereIn('id', $layerIds)->get(['freight_cents', 'freight_source']) as $layer) {
            $amount += $layer->freight_cents ?? 0;
            if ($layer->freight_source !== '') {
                $sources[$layer->freight_source] = true;
            }
        }
        $invoices = [];
        foreach (DB::table('freight_invoices as f')
            ->join('freight_invoice_layers as fl', fn (JoinClause $join) => $join->on('fl.invoice_id', '=', 'f.id')->on('fl.tenant_id', '=', 'f.tenant_id'))
            ->where('f.tenant_id', $this->tenancy->id())->whereIn('fl.layer_id', $layerIds)->distinct()->orderBy('f.invoice_number')->get(['f.invoice_number']) as $row) {
            /** @var object{invoice_number: string} $row */
            $invoices[] = $row->invoice_number;
        }
        $sources = array_keys($sources);
        sort($sources);

        return ['layers' => count($layerIds), 'amount_cents' => $amount, 'sources' => $sources, 'invoices' => $invoices];
    }

    /**
     * Freight and cost per article of the receipts of one source (the slip of an order, TAK-0093): the received quantity
     * in 1/10000 units, the purchase value and the freight over those layers, both in cents. The cost per unit including
     * freight follows from those two and the quantity.
     *
     * @return array<string, array{units: int, purchase_cents: int, freight_cents: int, unknown: bool}> by article id (unknown: a layer has no purchase price)
     */
    public function linesForSource(string $source): array
    {
        $layerIds = $this->layerIdsForSource($source);
        $lines = [];
        if ($layerIds === []) {
            return $lines;
        }
        foreach (StockLayer::query()->whereIn('id', $layerIds)->get(['article_id', 'quantity', 'unit_cost_cents', 'freight_cents']) as $layer) {
            $units = Quantity::parse($layer->quantity);
            $entry = $lines[$layer->article_id] ?? ['units' => 0, 'purchase_cents' => 0, 'freight_cents' => 0, 'unknown' => false];
            $entry['units'] += $units;
            if ($layer->unit_cost_cents === null) {
                // An unknown price stays unknown: never counted as zero.
                $entry['unknown'] = true;
            } else {
                $entry['purchase_cents'] += (int) round($layer->unit_cost_cents * $units / Quantity::SCALE);
            }
            $entry['freight_cents'] += $layer->freight_cents ?? 0;
            $lines[$layer->article_id] = $entry;
        }

        return $lines;
    }

    /**
     * The booked freight invoices, newest first (at most 500).
     *
     * @return list<array{id: string, invoice_number: string, carrier: string, invoice_date: string, amount_cents: int, note: string, created_by: string, created_at: string, layers: int}>
     */
    public function list(): array
    {
        $counts = [];
        foreach (FreightInvoiceLayer::query()->groupBy('invoice_id')->select('invoice_id')->selectRaw('count(*) as layers')->toBase()->get() as $row) {
            /** @var object{invoice_id: string, layers: int|string} $row */
            $counts[$row->invoice_id] = (int) $row->layers;
        }
        $invoices = [];
        foreach (FreightInvoice::query()->select(['id', 'invoice_number', 'carrier', 'invoice_date', 'amount_cents', 'note', 'created_by_name', 'created_at'])
            ->orderByDesc('invoice_date')->orderByDesc('created_at')->limit(500)->get() as $invoice) {
            $invoices[] = [...self::invoiceView($invoice), 'layers' => $counts[$invoice->id] ?? 0];
        }

        return $invoices;
    }

    /**
     * One freight invoice with its spread over the receipts; null when it does not exist here.
     *
     * @return array<string, mixed>|null
     */
    public function show(string $id): ?array
    {
        $invoice = FreightInvoice::query()->select(['id', 'invoice_number', 'carrier', 'invoice_date', 'amount_cents', 'note', 'created_by_name', 'created_at'])->find($id);
        if ($invoice === null) {
            return null;
        }
        $lines = [];
        foreach (DB::table('freight_invoice_layers as fl')
            ->join('stock_layers as l', fn (JoinClause $join) => $join->on('l.id', '=', 'fl.layer_id')->on('l.tenant_id', '=', 'fl.tenant_id'))
            ->join('articles as a', fn (JoinClause $join) => $join->on('a.id', '=', 'fl.article_id')->on('a.tenant_id', '=', 'fl.tenant_id'))
            ->where('fl.tenant_id', $this->tenancy->id())->where('fl.invoice_id', $invoice->id)->orderBy('a.code')
            ->get(['fl.layer_id', 'fl.article_id', 'fl.amount_cents', 'l.quantity', 'l.unit_cost_cents', 'l.received_at', 'a.code', 'a.name']) as $line) {
            /** @var object{layer_id: string, article_id: string, amount_cents: int|string, quantity: string, unit_cost_cents: int|string|null, received_at: string, code: string, name: string} $line */
            $lines[] = [
                'layer_id' => $line->layer_id, 'article_id' => $line->article_id, 'code' => $line->code, 'name' => $line->name,
                'received_at' => CarbonImmutable::parse($line->received_at)->toIso8601String(),
                'quantity' => Quantity::format(Quantity::parse($line->quantity)),
                'unit_cost_cents' => $line->unit_cost_cents === null ? null : (int) $line->unit_cost_cents,
                'amount_cents' => (int) $line->amount_cents,
            ];
        }

        return [...self::invoiceView($invoice), 'lines' => $lines];
    }

    /**
     * The receipts a freight invoice can belong to, newest first (at most 200): searched in article code and name and
     * in the note and source of the receipt; by default only receipts without a freight invoice.
     *
     * @return list<array<string, mixed>>
     */
    public function candidates(string $search, bool $all): array
    {
        $query = DB::table('stock_layers as l')
            ->join('articles as a', fn (JoinClause $join) => $join->on('a.id', '=', 'l.article_id')->on('a.tenant_id', '=', 'l.tenant_id'))
            ->leftJoin('stock_movements as m', fn (JoinClause $join) => $join->on('m.id', '=', 'l.movement_id')->on('m.tenant_id', '=', 'l.tenant_id'))
            ->where('l.tenant_id', $this->tenancy->id())->where('l.source', StockMovement::RECEIPT);
        if (! $all) {
            $query->where('l.freight_source', '<>', CostLayers::INVOICE);
        }
        $search = mb_strtolower(trim($search));
        if ($search !== '') {
            $like = '%'.addcslashes($search, '\\%_').'%';
            $query->where(fn (Builder $match) => $match->whereRaw('lower(a.code) like ?', [$like])->orWhereRaw('lower(a.name) like ?', [$like])
                ->orWhereRaw("lower(coalesce(m.note, '')) like ?", [$like])->orWhereRaw("lower(coalesce(m.source, '')) like ?", [$like]));
        }
        $rows = $query->orderByDesc('l.received_at')->orderBy('l.id')->limit(200)
            ->get(['l.id', 'l.article_id', 'l.quantity', 'l.unit_cost_cents', 'l.freight_cents', 'l.freight_source', 'l.received_at', 'a.code', 'a.name', 'm.note', 'm.source as movement_source']);
        $ids = $rows->pluck('id')->all();
        $invoices = [];
        if ($ids !== []) {
            foreach (DB::table('freight_invoice_layers as fl')
                ->join('freight_invoices as f', fn (JoinClause $join) => $join->on('f.id', '=', 'fl.invoice_id')->on('f.tenant_id', '=', 'fl.tenant_id'))
                ->where('fl.tenant_id', $this->tenancy->id())->whereIn('fl.layer_id', $ids)->orderBy('f.invoice_date')->get(['fl.layer_id', 'f.invoice_number']) as $row) {
                /** @var object{layer_id: string, invoice_number: string} $row */
                $invoices[$row->layer_id][] = $row->invoice_number;
            }
        }
        $candidates = [];
        foreach ($rows as $row) {
            /** @var object{id: string, article_id: string, quantity: string, unit_cost_cents: int|string|null, freight_cents: int|string|null, freight_source: string, received_at: string, code: string, name: string, note: string|null, movement_source: string|null} $row */
            $candidates[] = [
                'layer_id' => $row->id,
                'article_id' => $row->article_id,
                'code' => $row->code,
                'name' => $row->name,
                'received_at' => CarbonImmutable::parse($row->received_at)->toIso8601String(),
                'quantity' => Quantity::format(Quantity::parse($row->quantity)),
                'unit_cost_cents' => $row->unit_cost_cents === null ? null : (int) $row->unit_cost_cents,
                'freight_cents' => $row->freight_cents === null ? null : (int) $row->freight_cents,
                'freight_source' => $row->freight_source,
                'note' => trim(implode(' ', array_filter([(string) $row->movement_source, (string) $row->note]))),
                'invoices' => implode(', ', $invoices[$row->id] ?? []),
            ];
        }

        return $candidates;
    }

    /**
     * @return array{id: string, invoice_number: string, carrier: string, invoice_date: string, amount_cents: int, note: string, created_by: string, created_at: string}
     */
    public static function invoiceView(FreightInvoice $invoice): array
    {
        return [
            'id' => $invoice->id,
            'invoice_number' => $invoice->invoice_number,
            'carrier' => $invoice->carrier,
            'invoice_date' => $invoice->invoice_date->toDateString(),
            'amount_cents' => $invoice->amount_cents,
            'note' => $invoice->note,
            'created_by' => $invoice->created_by_name,
            'created_at' => $invoice->created_at->toIso8601String(),
        ];
    }
}
