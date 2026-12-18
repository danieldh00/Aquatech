<?php

namespace App\Domains\WorkOrders;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\InvoiceBook;
use App\Domains\Invoices\InvoiceRefused;
use App\Domains\Invoices\InvoiceSettings;
use App\Domains\Klanten\CustomerDirectory;
use App\Domains\Quotes\QuoteSettings;
use App\Domains\Settings\Modules;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The invoice of a work order (ADR 0080), through the invoice service of ADR 0050 (InvoiceBook::create with `links`).
 * With an accepted quote: the final invoice of the quote, plus the booked material that was not on the quote as
 * "Meerwerk". Without a quote: the booked material (else the planned material) at the sale price, plus the booked hours
 * rounded up to a quarter (else the hours of the steps) at the hourly rate. Always a draft: the office checks it.
 *
 * @phpstan-import-type Draft from InvoiceBook
 * @phpstan-import-type DraftLine from InvoiceBook
 */
final class WorkOrderInvoicer
{
    public function __construct(
        private readonly InvoiceBook $invoices,
        private readonly QuoteSource $quotes,
        private readonly WorkLog $log,
        private readonly ArticleDirectory $articles,
        private readonly CustomerDirectory $customers,
        private readonly QuoteSettings $quoting,
        private readonly Modules $modules,
        private readonly InvoiceSettings $invoiceSettings,
    ) {}

    /**
     * Makes the draft invoice. Refused when the work order already has an invoice that is not credited.
     *
     * @return array{invoice_id: string, warnings: list<string>}
     *
     * @throws WorkOrderRefused|InvoiceRefused
     */
    public function invoice(WorkOrder $workOrder, ?User $actor, bool $skipEmpty = false): array
    {
        return DB::transaction(function () use ($workOrder, $actor, $skipEmpty): array {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['work-order-invoice:'.$workOrder->id]);
            if ($this->hasInvoice($workOrder->id)) {
                throw WorkOrderRefused::because('already_invoiced');
            }
            $warnings = [];
            $fromQuote = $workOrder->quote_id === null ? null : $this->quotes->finalInvoiceDraft($workOrder->quote_id);
            if ($fromQuote !== null) {
                $draft = $fromQuote['draft'];
                // With sales orders the final invoice holds only the labour, but the material of the quote was delivered and invoiced by the orders: it is not "Meerwerk" (TAK-0192, F-04).
                $orderedCodes = array_values(array_map(mb_strtoupper(...), array_filter(array_map(static fn (array $line): string => (string) ($line['code'] ?? ''), $this->quotes->forCosting($fromQuote['links']['quote_id'] ?? $workOrder->quote_id)['lines'] ?? []))));
                $draft['lines'] = [...($draft['lines'] ?? []), ...$this->extraMaterial($workOrder, $draft['lines'] ?? [], $warnings, $orderedCodes)];
                $links = ['source' => 'werkorder', 'quote_id' => $fromQuote['links']['quote_id'] ?? $workOrder->quote_id, 'work_order_id' => $workOrder->id];
            } else {
                $draft = $this->standalone($workOrder, $warnings);
                $links = ['source' => 'werkorder', 'work_order_id' => $workOrder->id];
            }
            $reference = trim((string) ($draft['reference'] ?? ''));
            $draft['reference'] = mb_substr($reference !== '' ? $reference.' · '.$workOrder->number : 'Werkorder '.$workOrder->number, 0, 200);
            if (($draft['lines'] ?? []) === [] && $skipEmpty) {
                throw WorkOrderRefused::because('nothing_to_invoice');
            }
            if (($draft['lines'] ?? []) === []) {
                $warnings[] = 'Op deze werkorder is niets geboekt: vul de regels zelf in.';
            }
            $invoice = $this->invoices->create($draft, $links, $actor?->id);

            return ['invoice_id' => $invoice->id, 'warnings' => $warnings];
        });
    }

    /**
     * After Gereed: a draft invoice when the module Facturen is on, the setting "conceptfactuur bij Gereed" is on (default),
     * the work order has none yet and something is booked. Never refuses.
     */
    public function draftOnDone(WorkOrder $workOrder, ?User $actor): ?string
    {
        if (! $this->modules->isOn('facturen') || ! $this->invoiceSettings->get()['draft_on_done'] || $this->hasInvoice($workOrder->id)) {
            return null;
        }
        try {
            return $this->invoice($workOrder, $actor, true)['invoice_id'];
        } catch (WorkOrderRefused|InvoiceRefused) {
            return null;
        }
    }

    /**
     * Whether the work order has an invoice that still counts (not credited, not a deposit).
     */
    public function hasInvoice(string $workOrderId): bool
    {
        return Invoice::query()->where('work_order_id', $workOrderId)->where('kind', Invoice::INVOICE)
            ->whereNull('credited_at')->whereNull('deposit')->exists();
    }

    /**
     * The invoices of a work order for the screen, newest first.
     *
     * @return list<array{id: string, number: string|null, status: string, kind: string, total_cents: int, credited: bool}>
     */
    public function forWorkOrder(string $workOrderId): array
    {
        $rows = [];
        foreach (Invoice::query()->select(['id', 'number', 'status', 'kind', 'total_cents', 'credited_at', 'created_at'])
            ->where('work_order_id', $workOrderId)->orderByDesc('created_at')->limit(50)->get() as $invoice) {
            $rows[] = [
                'id' => $invoice->id, 'number' => $invoice->number, 'status' => $invoice->status, 'kind' => $invoice->kind,
                'total_cents' => (int) $invoice->total_cents, 'credited' => $invoice->credited_at !== null,
            ];
        }

        return $rows;
    }

    /**
     * Booked material that is not on the quote: extra lines "Meerwerk: …" at the sale price.
     *
     * @param  list<DraftLine>  $quoted
     * @param  list<string>  $warnings
     * @param  list<string>  $alsoQuotedCodes  upper-case codes of the quote's own lines that are not in the draft (an order invoiced them)
     * @return list<DraftLine>
     */
    private function extraMaterial(WorkOrder $workOrder, array $quoted, array &$warnings, array $alsoQuotedCodes = []): array
    {
        $quotedIds = array_filter(array_map(static fn (array $line): ?string => $line['article_id'] ?? null, $quoted));
        $quotedCodes = [...array_map(mb_strtoupper(...), array_filter(array_map(static fn (array $line): string => (string) ($line['code'] ?? ''), $quoted))), ...$alsoQuotedCodes];
        $extra = [];
        foreach ($this->log->forWorkOrder($workOrder->id)['materials'] as $material) {
            if ($material->quantity_hundredths <= 0) {
                continue;
            }
            $code = mb_strtoupper($material->code);
            if (($material->article_id !== null && in_array($material->article_id, $quotedIds, true)) || ($code !== '' && in_array($code, $quotedCodes, true))) {
                continue;
            }
            $key = $material->article_id ?? $code;
            $extra[$key] ??= ['article_id' => $material->article_id, 'code' => $material->code, 'description' => $material->description, 'unit' => $material->unit, 'quantity_hundredths' => 0];
            $extra[$key]['quantity_hundredths'] += $material->quantity_hundredths;
        }
        $lines = $this->priced(array_values($extra), $warnings);

        return array_map(static fn (array $line): array => ['description' => 'Meerwerk: '.$line['description']] + $line, $lines);
    }

    /**
     * The invoice of a work order without a quote.
     *
     * @param  list<string>  $warnings
     * @return Draft
     */
    private function standalone(WorkOrder $workOrder, array &$warnings): array
    {
        $logged = $this->log->forWorkOrder($workOrder->id);
        $used = [];
        foreach ($logged['materials'] as $material) {
            if ($material->quantity_hundredths > 0) {
                $used[] = ['article_id' => $material->article_id, 'code' => $material->code, 'description' => $material->description, 'unit' => $material->unit, 'quantity_hundredths' => $material->quantity_hundredths];
            }
        }
        $source = $used !== [] ? $used : array_values(array_filter(
            WorkOrderData::clean($workOrder->data)['materials'],
            static fn (array $material): bool => $material['quantity_hundredths'] > 0,
        ));
        $merged = [];
        foreach ($source as $material) {
            $key = $material['article_id'] ?? mb_strtoupper($material['code'] !== '' ? $material['code'] : $material['description']);
            $merged[$key] ??= ['article_id' => $material['article_id'], 'code' => $material['code'], 'description' => $material['description'], 'unit' => $material['unit'], 'quantity_hundredths' => 0];
            $merged[$key]['quantity_hundredths'] += $material['quantity_hundredths'];
        }
        $lines = $this->priced(array_values($merged), $warnings);

        $minutes = array_sum(array_map(static fn (WorkOrderHour $hour): int => $hour->minutes, $logged['hours']));
        $hundredths = $minutes > 0
            ? (int) (ceil($minutes / 15) * 25)
            : (int) round(array_sum(array_map(
                static fn (array $step): float => $step['actual_hours'] ?? $step['hours'],
                WorkOrderData::clean($workOrder->data)['steps'],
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
            'lines' => $lines,
        ];
    }

    /**
     * Material lines with the sale price and VAT rate of the article (excl. VAT); an unknown price stays 0 with a warning.
     *
     * @param  list<array{article_id: string|null, code: string, description: string, unit: string, quantity_hundredths: int}>  $materials
     * @param  list<string>  $warnings
     * @return list<DraftLine>
     */
    private function priced(array $materials, array &$warnings): array
    {
        $ids = array_values(array_filter(array_column($materials, 'article_id')));
        $codes = array_values(array_filter(array_column($materials, 'code')));
        $byId = [];
        foreach ($ids === [] ? [] : $this->articles->orderable($ids) as $article) {
            $byId[$article['id']] = $article;
        }
        $byCode = [];
        foreach ($codes === [] ? [] : $this->articles->orderable(null, $codes) as $article) {
            $byCode[mb_strtoupper($article['code'])] = $article;
        }
        $lines = [];
        foreach ($materials as $material) {
            $article = ($material['article_id'] !== null ? $byId[$material['article_id']] ?? null : null) ?? $byCode[mb_strtoupper($material['code'])] ?? null;
            if ($article === null) {
                $warnings[] = 'Geen verkoopprijs voor '.($material['code'] !== '' ? $material['code'] : $material['description']).': vul die op de factuur in.';
            }
            $lines[] = [
                'article_id' => $article['id'] ?? $material['article_id'], 'code' => $material['code'] !== '' ? $material['code'] : null,
                'description' => $material['description'] !== '' ? $material['description'] : $material['code'],
                'quantity_hundredths' => $material['quantity_hundredths'], 'unit' => $material['unit'] !== '' ? $material['unit'] : null,
                'unit_price_cents' => $article['sale_price_cents'] ?? 0, 'vat_rate' => $article['vat_rate'] ?? 21, 'revenue_group' => 'producten',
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
