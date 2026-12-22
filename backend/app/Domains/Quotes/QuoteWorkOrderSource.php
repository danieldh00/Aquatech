<?php

namespace App\Domains\Quotes;

use App\Domains\WorkOrders\QuoteSource;

/**
 * What Werkorders reads from Offertes (ADR 0070, 0080): an accepted quote to plan as a work order (lines, customer,
 * work address = the delivery address when it differs) and the final invoice of the quote as a draft. Werkorders
 * never reads the quote tables itself.
 */
final class QuoteWorkOrderSource implements QuoteSource
{
    public function __construct(private readonly QuoteBook $book, private readonly QuoteInvoicer $invoicer) {}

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
        $lines = [];
        foreach ($quote->lines as $line) {
            if (! $line->counts()) {
                continue;
            }
            $lines[] = [
                'section' => $line->section, 'article_id' => $line->article_id, 'code' => $line->code,
                'description' => $line->description, 'quantity_hundredths' => $line->quantity_hundredths, 'unit' => $line->unit,
            ];
        }

        return [
            'id' => $quote->id, 'number' => $quote->number, 'status' => $quote->status, 'title' => $quote->title,
            'owner_id' => $quote->owner_id, 'customer_id' => $quote->customer_id, 'customer' => $customer,
            'plan_id' => $quote->plan_id, 'plan_title' => $quote->plan_title, 'internal_note' => $quote->internal_note, 'lines' => $lines,
        ];
    }

    public function finalInvoiceDraft(string $quoteId): ?array
    {
        return $this->invoicer->finalInvoiceDraft($quoteId);
    }

    public function forCosting(string $quoteId): ?array
    {
        if (preg_match('/^[0-9a-fA-F-]{36}$/', $quoteId) !== 1 || ! Quote::query()->whereKey($quoteId)->whereNull('deleted_at')->exists()) {
            return null;
        }
        $quote = $this->book->fresh($quoteId);
        $lines = [];
        foreach ($quote->lines as $line) {
            if ($line->counts()) {
                $lines[] = [
                    'section' => $line->section, 'code' => $line->code, 'description' => $line->description, 'unit' => $line->unit,
                    'quantity_hundredths' => $line->quantity_hundredths, 'unit_price_cents' => $line->netUnitPriceCents(), 'amount_cents' => $line->amount_cents,
                ];
            }
        }

        return [
            'id' => $quote->id, 'number' => $quote->number, 'discount_type' => $quote->discount_type, 'discount_bp' => $quote->discount_bp,
            'discount_cents' => $quote->discount_cents, 'discount_note' => $quote->discount_note ?? '', 'lines' => $lines,
        ];
    }
}
