<?php

namespace App\Domains\Invoices\Http;

use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\InvoiceBook;
use App\Domains\Invoices\InvoiceLine;
use App\Domains\Invoices\InvoiceMath;

/**
 * The fields of an invoice the API returns. Never the whole model. Quantities as decimal text ("1.25"), money in cents.
 */
final class InvoiceData
{
    /**
     * @return array<string, mixed>
     */
    public static function summary(Invoice $invoice): array
    {
        return [
            'id' => $invoice->id,
            'number' => $invoice->number,
            'status' => $invoice->status,
            'status_label' => Invoice::STATUSES[$invoice->status] ?? $invoice->status,
            'kind' => $invoice->kind,
            'kind_label' => Invoice::KINDS[$invoice->kind] ?? $invoice->kind,
            'credit_of_id' => $invoice->credit_of_id,
            'customer_id' => $invoice->customer_id,
            'debtor_id' => $invoice->debtor_id,
            'source' => $invoice->source,
            'invoice_date' => $invoice->invoice_date->toDateString(),
            'due_date' => $invoice->due_date->toDateString(),
            'customer_name' => $invoice->customer_name,
            'reference' => $invoice->reference,
            'excl_cents' => $invoice->excl_cents,
            'vat_cents' => $invoice->vat_cents,
            'total_cents' => $invoice->total_cents,
            'overdue' => $invoice->status === Invoice::FINAL && ! $invoice->isCredit() && $invoice->credited_at === null && $invoice->due_date->endOfDay()->isPast(),
            'paid_at' => $invoice->paid_at?->toIso8601ZuluString(),
            'credited_at' => $invoice->credited_at?->toIso8601ZuluString(),
            'sent_at' => $invoice->sent_at?->toIso8601ZuluString(),
            'handed_over_at' => $invoice->handed_over_at?->toIso8601ZuluString(),
            'exported_at' => $invoice->exported_at?->toIso8601ZuluString(),
            'created_at' => $invoice->created_at?->toIso8601ZuluString(),
        ];
    }

    /**
     * @param  array{number: string|null}|null  $creditOf
     * @param  list<array{id: string, number: string|null, status: string}>  $credits
     * @return array<string, mixed>
     */
    public static function full(Invoice $invoice, ?array $creditOf = null, array $credits = []): array
    {
        return [
            ...self::summary($invoice),
            'version' => InvoiceBook::version($invoice),
            'payment_days' => $invoice->payment_days,
            'language' => $invoice->language,
            'customer' => $invoice->customer,
            'intro' => $invoice->intro,
            'notes' => $invoice->notes,
            'prices_incl' => $invoice->prices_incl,
            'vat_reverse_charge' => $invoice->vat_reverse_charge,
            'discount_type' => $invoice->discount_type,
            'discount_bp' => $invoice->discount_bp,
            'discount_cents' => $invoice->discount_cents,
            'discount_note' => $invoice->discount_note,
            'subtotal_cents' => $invoice->subtotal_cents,
            'discount_total_cents' => $invoice->discount_total_cents,
            'vat' => $invoice->vat_breakdown['vat'] ?? [],
            'categories' => $invoice->vat_breakdown['categories'] ?? [],
            'web_order_id' => $invoice->web_order_id,
            'quote_id' => $invoice->quote_id,
            'work_order_id' => $invoice->work_order_id,
            'deposit' => $invoice->deposit,
            'paid_via' => $invoice->paid_via,
            'finalized_at' => $invoice->finalized_at?->toIso8601ZuluString(),
            'sent_to' => $invoice->sent_to,
            'send_error' => $invoice->send_error,
            'no_reminder_until' => $invoice->no_reminder_until?->toDateString(),
            'credit_of_number' => $creditOf['number'] ?? null,
            'credits' => $credits,
            'lines' => $invoice->lines->map(static fn (InvoiceLine $line): array => self::line($line))->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function line(InvoiceLine $line): array
    {
        return [
            'id' => $line->id,
            'article_id' => $line->article_id,
            'code' => $line->code,
            'description' => $line->description,
            'quantity' => self::quantity($line->quantity_hundredths),
            'unit' => $line->unit,
            'unit_price_cents' => $line->unit_price_cents,
            'amount_cents' => $line->amount_cents,
            'vat_rate' => $line->vat_rate,
            'revenue_group' => $line->revenue_group,
            'revenue_group_label' => InvoiceMath::GROUPS[$line->revenue_group] ?? $line->revenue_group,
            'is_deposit' => $line->is_deposit,
        ];
    }

    /** Hundredths to decimal text without trailing zeros ("2", "-1.25"). */
    public static function quantity(int $hundredths): string
    {
        $sign = $hundredths < 0 ? '-' : '';
        $absolute = abs($hundredths);
        $fraction = rtrim(str_pad((string) ($absolute % 100), 2, '0', STR_PAD_LEFT), '0');

        return $sign.intdiv($absolute, 100).($fraction === '' ? '' : '.'.$fraction);
    }
}
