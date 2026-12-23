<?php

namespace App\Domains\Invoices;

/**
 * Read-only view on the invoices of quotes, for the domain Quotes (ADR 0070): which invoices hang on a quote, and which
 * quotes of a list have one. Plain arrays, so the domain Quotes never holds an invoice model.
 *
 * @phpstan-type QuoteInvoice array{id: string, number: string|null, status: string, kind: string, total_cents: int, deposit: bool, instalment: bool, credited: bool, lines: list<array{vat_rate: int, amount_cents: int}>}
 */
final class QuoteInvoices
{
    /**
     * The invoices of a quote, oldest first, with the lines of the deposit invoices (for the deduction on the final one).
     *
     * @return list<QuoteInvoice>
     */
    public function forQuote(string $quoteId): array
    {
        $invoices = Invoice::query()->select(['id', 'number', 'status', 'kind', 'total_cents', 'deposit', 'credited_at', 'created_at'])
            ->where('quote_id', $quoteId)->orderBy('created_at')->get();
        $out = [];
        foreach ($invoices as $invoice) {
            $lines = [];
            if ($invoice->deposit !== null) {
                foreach (InvoiceLine::query()->select(['vat_rate', 'amount_cents'])->where('invoice_id', $invoice->id)->get() as $line) {
                    $lines[] = ['vat_rate' => $line->vat_rate, 'amount_cents' => $line->amount_cents];
                }
            }
            $out[] = [
                'id' => $invoice->id, 'number' => $invoice->number, 'status' => $invoice->status, 'kind' => $invoice->kind,
                'total_cents' => $invoice->total_cents, 'deposit' => $invoice->deposit !== null, 'instalment' => isset($invoice->deposit['instalment_id']), 'credited' => $invoice->credited_at !== null,
                'lines' => $lines,
            ];
        }

        return $out;
    }

    /**
     * Of the given quotes, the ids that have an invoice (any kind).
     *
     * @param  list<string>  $quoteIds
     * @return array<string, true>
     */
    public function quotesWithInvoice(array $quoteIds): array
    {
        if ($quoteIds === []) {
            return [];
        }
        $found = [];
        foreach (Invoice::query()->whereIn('quote_id', $quoteIds)->distinct()->pluck('quote_id') as $id) {
            if (is_string($id)) {
                $found[$id] = true;
            }
        }

        return $found;
    }
}
