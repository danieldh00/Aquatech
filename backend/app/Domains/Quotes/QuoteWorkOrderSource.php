<?php

namespace App\Domains\Quotes;

use App\Domains\Webshop\Orders\QuoteOrderPlacer;
use App\Domains\WorkOrders\QuoteSource;
use App\Domains\WorkOrders\WorkOrder;
use Illuminate\Database\Eloquent\Builder;

/**
 * What Werkorders reads from Offertes (ADR 0070, 0080): an accepted quote to plan as a work order (lines, customer,
 * work address = the delivery address when it differs) and the final invoice of the quote as a draft. Werkorders
 * never reads the quote tables itself.
 */
final class QuoteWorkOrderSource implements QuoteSource
{
    public function __construct(private readonly QuoteBook $book, private readonly QuoteInvoicer $invoicer, private readonly QuoteOrderPlacer $orders) {}

    public function plannable(string $search, ?string $ownerId, int $limit): array
    {
        $quotes = Quote::query()->select(['id', 'number', 'title', 'customer', 'quote_date'])->whereNull('deleted_at')->where('status', 'akkoord')
            ->when($ownerId !== null, static fn (Builder $query): Builder => $query->where('owner_id', $ownerId))
            ->whereNotIn('id', WorkOrder::query()->select('quote_id')->whereNotNull('quote_id')->whereNull('deleted_at'));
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
        // Next to a sales order only the labour is left, without the discount: the rest is cost and revenue of that order (as in QuoteInvoicer).
        $ordered = $this->orders->hasLiveOrder($quote->id);
        $lines = [];
        foreach ($quote->lines as $line) {
            if ($line->counts() && (! $ordered || $line->section === 'arbeid')) {
                $lines[] = [
                    'section' => $line->section, 'code' => $line->code, 'description' => $line->description, 'unit' => $line->unit,
                    'quantity_hundredths' => $line->quantity_hundredths, 'unit_price_cents' => $line->netUnitPriceCents(), 'amount_cents' => $line->amount_cents,
                ];
            }
        }

        return [
            'id' => $quote->id, 'number' => $quote->number, 'discount_type' => $quote->discount_type, 'discount_bp' => $ordered ? 0 : $quote->discount_bp,
            'discount_cents' => $ordered ? 0 : $quote->discount_cents, 'discount_note' => $quote->discount_note ?? '', 'lines' => $lines,
        ];
    }
}
