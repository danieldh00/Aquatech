<?php

namespace App\Domains\Invoices;

use App\Domains\Klanten\Debtor;
use App\Support\Spreadsheet\XlsxWriter;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * The export of final invoices to the bookkeeping as Excel (never CSV): one row per invoice and revenue category with
 * its ledger account, amounts in euros with two decimals.
 */
final class InvoiceExport
{
    public function __construct(private readonly InvoiceSettings $settings, private readonly XlsxWriter $writer) {}

    public function workbook(?string $from, ?string $to, bool $onlyNew): string
    {
        $categories = $this->settings->get()['categories'];
        $invoices = $this->query($from, $to, $onlyNew)->select(Invoice::COLUMNS)->orderBy('number_year')->orderBy('number_prefix')->orderBy('number_sequence')->get();
        $debtorIds = array_values(array_filter($invoices->pluck('debtor_id')->unique()->all(), 'is_string'));
        $numbers = [];
        if ($debtorIds !== []) {
            foreach (Debtor::query()->whereIn('id', $debtorIds)->get(['id', 'number']) as $debtor) {
                $numbers[$debtor->id] = $debtor->number;
            }
        }

        $rows = [];
        foreach ($invoices as $invoice) {
            foreach ($invoice->vat_breakdown['categories'] ?? [] as $category) {
                $key = InvoiceMath::key($category['group'], $category['rate']);
                $rows[] = [
                    $invoice->number, Invoice::KINDS[$invoice->kind] ?? $invoice->kind, $invoice->invoice_date->format('d-m-Y'), $invoice->due_date->format('d-m-Y'),
                    $invoice->debtor_id !== null ? ($numbers[$invoice->debtor_id] ?? null) : null, $invoice->customer_name,
                    $invoice->customer['email'] ?? null, $invoice->customer['vat_number'] ?? null, $invoice->reference,
                    $categories[$key]['name'] ?? $key, $categories[$key]['account'] ?? '', $category['rate'],
                    self::euros($category['excl_cents']), self::euros($category['vat_cents']), self::euros($category['excl_cents'] + $category['vat_cents']),
                ];
            }
        }

        return $this->writer->build([[
            'name' => 'Facturen',
            'header' => ['Nummer', 'Soort', 'Datum', 'Vervaldatum', 'Debiteur', 'Klant', 'E-mail', 'Btw-nummer klant', 'Betreft', 'Omzetcategorie', 'Grootboek', 'Btw %', 'Bedrag excl.', 'Btw', 'Totaal'],
            'rows' => $rows,
        ]]);
    }

    public function mark(?string $from, ?string $to, bool $onlyNew): int
    {
        return $this->query($from, $to, $onlyNew)->update(['exported_at' => CarbonImmutable::now()]);
    }

    /**
     * @return Builder<Invoice>
     */
    private function query(?string $from, ?string $to, bool $onlyNew): Builder
    {
        return Invoice::query()->where('status', '!=', Invoice::DRAFT)
            ->when($from !== null, fn (Builder $query) => $query->where('invoice_date', '>=', $from))
            ->when($to !== null, fn (Builder $query) => $query->where('invoice_date', '<=', $to))
            ->when($onlyNew, fn (Builder $query) => $query->whereNull('exported_at'));
    }

    private static function euros(int $cents): float
    {
        return $cents / 100;
    }
}
