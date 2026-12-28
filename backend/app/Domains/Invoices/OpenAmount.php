<?php

namespace App\Domains\Invoices;

/**
 * What is still to pay on an invoice: its total minus its final credit notes, while it is final and not paid. The one rule
 * behind every "Openstaand" (ADR 0119). A credit note itself is never open: it only lowers its own invoice, so one on an
 * invoice that was paid already does not make the open amount too low for ever.
 */
final class OpenAmount
{
    /** The rule as an SQL expression, for a query on the table `invoices` under its own name. */
    public const string SQL = "(CASE WHEN invoices.status = 'definitief' AND invoices.kind = 'factuur' AND invoices.credited_at IS NULL THEN "
        .'CASE WHEN invoices.total_cents <= 0 THEN invoices.total_cents ELSE GREATEST(0, invoices.total_cents + COALESCE(('
        ."SELECT SUM(credit_notes.total_cents) FROM invoices AS credit_notes WHERE credit_notes.tenant_id = invoices.tenant_id AND credit_notes.credit_of_id = invoices.id AND credit_notes.status <> 'concept'"
        .'), 0)) END ELSE 0 END)';

    /** What is left of the total of this invoice after its final credit notes, never below zero. */
    public static function of(Invoice $invoice): int
    {
        return max(0, $invoice->total_cents + (int) Invoice::query()->where('credit_of_id', $invoice->id)->where('status', '!=', Invoice::DRAFT)->sum('total_cents'));
    }
}
