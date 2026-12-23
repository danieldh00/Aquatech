<?php

namespace App\Domains\Invoices;

use App\Domains\Klanten\Debtor;
use App\Domains\Quotes\DocumentKind;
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
        $invoices = DocumentKind::select($this->query($from, $to, $onlyNew)->select(Invoice::COLUMNS), 'invoices')->orderBy('number_year')->orderBy('number_prefix')->orderBy('number_sequence')->get();
        $debtorIds = array_values(array_filter($invoices->pluck('debtor_id')->unique()->all(), 'is_string'));
        $numbers = [];
        if ($debtorIds !== []) {
            foreach (Debtor::query()->whereIn('id', $debtorIds)->get(['id', 'number']) as $debtor) {
                $numbers[$debtor->id] = $debtor->number;
            }
        }

        // The same four sheets as the old app (hub facturen.js): revenue lines per invoice per revenue category (the
        // sales booking), one line per invoice, totals per category (to check against the bookkeeping) and the debtors.
        $revenue = [];
        $perInvoice = [];
        /** @var array<string, array{0: string, 1: string, 2: string, 3: int, 4: int, 5: int}> $sums */
        $sums = [];
        $debtors = [];
        foreach ($invoices as $invoice) {
            $debtorNumber = $invoice->debtor_id !== null ? ($numbers[$invoice->debtor_id] ?? null) : null;
            $customer = $invoice->customer;
            foreach ($invoice->vat_breakdown['categories'] ?? [] as $category) {
                $key = InvoiceMath::key($category['group'], $category['rate']);
                $name = $categories[$key]['name'] ?? $key;
                $account = $categories[$key]['account'] ?? '';
                $revenue[] = [
                    $invoice->number, Invoice::KINDS[$invoice->kind] ?? $invoice->kind, $invoice->invoice_date->format('d-m-Y'), $invoice->due_date->format('d-m-Y'),
                    $debtorNumber, $invoice->customer_name, $customer['email'] ?? null, $customer['vat_number'] ?? null, $invoice->reference,
                    $name, $account, $category['rate'],
                    self::euros($category['excl_cents']), self::euros($category['vat_cents']), self::euros($category['excl_cents'] + $category['vat_cents']),
                ];
                $sumKey = $name.'|'.$account.'|'.$category['rate'];
                $sums[$sumKey] ??= [$name, $account, $category['rate'].'%', 0, 0, 0];
                $sums[$sumKey][3] += $category['excl_cents'];
                $sums[$sumKey][4] += $category['vat_cents'];
                $sums[$sumKey][5] += $category['excl_cents'] + $category['vat_cents'];
            }
            $vatOf = static function (int $rate) use ($invoice): int {
                foreach ($invoice->vat_breakdown['vat'] ?? [] as $row) {
                    if ($row['rate'] === $rate) {
                        return $row['vat_cents'];
                    }
                }

                return 0;
            };
            $perInvoice[] = [
                $invoice->number, Invoice::KINDS[$invoice->kind] ?? $invoice->kind, $invoice->invoice_date->format('d-m-Y'), $invoice->due_date->format('d-m-Y'),
                $debtorNumber, $invoice->customer_name, Invoice::STATUSES[$invoice->status] ?? $invoice->status,
                self::euros($invoice->excl_cents), self::euros($vatOf(21)), self::euros($vatOf(9)), self::euros($invoice->total_cents),
                $invoice->paid_at?->setTimezone('Europe/Amsterdam')->format('d-m-Y'), DocumentKind::of($invoice)['sales_kind_label'],
            ];
            $debtorKey = $debtorNumber ?? mb_strtolower(trim((string) $invoice->customer_name));
            if ($debtorKey !== '' && ! isset($debtors[$debtorKey])) {
                $debtors[$debtorKey] = [
                    $debtorNumber, $invoice->customer_name, $customer['contact'] ?? null, str_replace("\n", ', ', (string) ($customer['address'] ?? '')),
                    $customer['email'] ?? null, $customer['phone'] ?? null, $customer['vat_number'] ?? null,
                ];
            }
        }

        return $this->writer->build([
            [
                'name' => 'Omzetregels',
                'header' => ['Nummer', 'Soort', 'Datum', 'Vervaldatum', 'Debiteur', 'Klant', 'E-mail', 'Btw-nummer klant', 'Betreft', 'Omzetcategorie', 'Grootboek', 'Btw %', 'Bedrag excl.', 'Btw', 'Totaal'],
                'rows' => $revenue,
            ],
            [
                'name' => 'Facturen',
                'header' => ['Nummer', 'Soort', 'Datum', 'Vervaldatum', 'Debiteur', 'Klant', 'Status', 'Excl. btw', 'Btw 21%', 'Btw 9%', 'Totaal', 'Betaald op', 'Handel of installatie'],
                'rows' => $perInvoice,
            ],
            [
                'name' => 'Totalen per categorie',
                'header' => ['Omzetcategorie', 'Grootboek', 'Btw %', 'Bedrag excl.', 'Btw', 'Totaal'],
                'rows' => array_values(array_map(static fn (array $sum): array => [$sum[0], $sum[1], $sum[2], self::euros($sum[3]), self::euros($sum[4]), self::euros($sum[5])], $sums)),
            ],
            [
                'name' => 'Debiteuren',
                'header' => ['Debiteurnummer', 'Naam', 'T.a.v.', 'Adres', 'E-mail', 'Telefoon', 'Btw-nummer'],
                'rows' => array_values($debtors),
            ],
        ]);
    }

    /** Marks what was in the file made at `$exportedAt`: an invoice that became final after it stays new. */
    public function mark(?string $from, ?string $to, bool $onlyNew, CarbonImmutable $exportedAt): int
    {
        return $this->query($from, $to, $onlyNew)
            ->where(static fn (Builder $query) => $query->whereNull('finalized_at')->orWhere('finalized_at', '<=', $exportedAt))->update(['exported_at' => CarbonImmutable::now()]);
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
