<?php

namespace App\Domains\Quotes;

use App\Domains\Invoices\Http\InvoiceData;
use App\Domains\Planner\Plan;
use App\Domains\Planner\PlanSummary;

/**
 * The fields of a quote the API returns (ADR 0070), never the whole model. Quantities as decimal text, money in cents.
 * The public view leaves out everything internal: notes, owner, the link state and, with the layout "totaal", the
 * prices of the fixed lines.
 *
 * @phpstan-import-type QuoteInvoice from \App\Domains\Invoices\QuoteInvoices
 */
final class QuoteData
{
    /**
     * @param  array{id: string, name: string}|null  $owner
     * @return array<string, mixed>
     */
    public static function summary(Quote $quote, ?array $owner, bool $invoiced): array
    {
        return [
            'id' => $quote->id,
            'number' => $quote->number,
            'status' => $quote->status,
            'status_label' => Quote::STATUSES[$quote->status] ?? $quote->status,
            'title' => $quote->title,
            'customer_id' => $quote->customer_id,
            'customer_name' => $quote->customer_name,
            'source' => $quote->source,
            'quote_date' => $quote->quote_date->toDateString(),
            'valid_until' => $quote->valid_until->toDateString(),
            'expired' => $quote->isExpired() && in_array($quote->status, [Quote::DRAFT, Quote::SENT], true),
            'excl_cents' => $quote->excl_cents,
            'total_cents' => $quote->total_cents,
            'owner' => $owner,
            'sent_at' => $quote->sent_at?->toIso8601ZuluString(),
            'viewed_at' => $quote->viewed_at?->toIso8601ZuluString(),
            'responded_at' => $quote->responded_at?->toIso8601ZuluString(),
            'archived_at' => $quote->archived_at?->toIso8601ZuluString(),
            'invoiced' => $invoiced,
            'created_at' => $quote->created_at?->toIso8601ZuluString(),
            'updated_at' => $quote->updated_at?->toIso8601ZuluString(),
        ];
    }

    /**
     * @param  array{id: string, name: string}|null  $owner
     * @param  list<QuoteInvoice>  $invoices
     * @return array<string, mixed>
     */
    public static function full(Quote $quote, ?array $owner, array $invoices, ?string $link): array
    {
        $acceptance = $quote->acceptance;
        $hasFull = false;
        $hasDeposit = false;
        foreach ($invoices as $invoice) {
            if ($invoice['kind'] === 'factuur' && ! $invoice['credited']) {
                $invoice['deposit'] ? $hasDeposit = true : $hasFull = true;
            }
        }
        $deposit = QuoteBook::depositAmount($quote);

        return [
            ...self::summary($quote, $owner, $invoices !== []),
            'reference' => $quote->reference,
            'customer' => $quote->customer,
            'delivery_same' => $quote->delivery_same,
            'delivery_address' => $quote->delivery_address,
            'intro' => $quote->intro,
            'terms' => $quote->terms,
            'internal_note' => $quote->internal_note,
            'discount_type' => $quote->discount_type,
            'discount_bp' => $quote->discount_bp,
            'discount_cents' => $quote->discount_cents,
            'discount_note' => $quote->discount_note,
            'payment_days' => $quote->payment_days,
            'language' => $quote->language,
            'vat_reverse_charge' => $quote->vat_reverse_charge,
            'layout' => $quote->layout,
            'deposit' => ['on' => $quote->deposit_on, 'type' => $quote->deposit_type, 'bp' => $quote->deposit_bp, 'cents' => $quote->deposit_cents],
            'deposit_amount_cents' => $deposit,
            'plan_id' => $quote->plan_id,
            'plan_title' => $quote->plan_title,
            'subtotal_cents' => $quote->subtotal_cents,
            'discount_total_cents' => $quote->discount_total_cents,
            'vat_cents' => $quote->vat_cents,
            'vat' => $quote->vat_breakdown['vat'] ?? [],
            'sections' => self::sections($quote->vat_breakdown['sections'] ?? []),
            'lines' => array_values(array_map(static fn (QuoteLine $line): array => self::line($line, true, true), $quote->lines->all())),
            'share' => [
                'active' => $quote->share_hash !== null,
                'url' => $link,
                'shared_at' => $quote->shared_at?->toIso8601ZuluString(),
                'viewed_at' => $quote->viewed_at?->toIso8601ZuluString(),
                'last_viewed_at' => $quote->last_viewed_at?->toIso8601ZuluString(),
                'view_count' => $quote->view_count,
            ],
            'sent_to' => $quote->sent_to,
            'send_error' => $quote->send_error,
            'acceptance' => $acceptance === null ? null : [
                'answer' => is_string($acceptance['answer'] ?? null) ? $acceptance['answer'] : '',
                'name' => is_string($acceptance['name'] ?? null) ? $acceptance['name'] : '',
                'at' => is_string($acceptance['at'] ?? null) ? $acceptance['at'] : null,
                'via' => is_string($acceptance['via'] ?? null) ? $acceptance['via'] : '',
                'signature' => is_string($acceptance['signature'] ?? null) ? $acceptance['signature'] : null,
                'reason' => is_string($acceptance['reason'] ?? null) ? $acceptance['reason'] : null,
                'total_cents' => is_int($acceptance['total_cents'] ?? null) ? $acceptance['total_cents'] : $quote->total_cents,
                'options' => array_values(array_filter(is_array($acceptance['options'] ?? null) ? $acceptance['options'] : [], is_string(...))),
            ],
            'locked' => $quote->isLocked(),
            'invoices' => array_map(static fn (array $invoice): array => [
                'id' => $invoice['id'], 'number' => $invoice['number'], 'status' => $invoice['status'], 'kind' => $invoice['kind'],
                'total_cents' => $invoice['total_cents'], 'deposit' => $invoice['deposit'],
            ], $invoices),
            'can_invoice' => $quote->status === Quote::ACCEPTED && ! $hasFull,
            'can_deposit_invoice' => $quote->status === Quote::ACCEPTED && $deposit > 0 && ! $hasDeposit && ! $hasFull,
        ];
    }

    /**
     * What the customer sees through the public link.
     *
     * @param  array<string, string|null>  $company
     * @return array<string, mixed>
     */
    public static function public(Quote $quote, array $company): array
    {
        $totalOnly = $quote->layout === 'totaal';
        $acceptance = $quote->acceptance;

        return [
            'number' => $quote->number,
            'title' => $quote->title,
            'status' => $quote->status,
            'status_label' => Quote::STATUSES[$quote->status] ?? $quote->status,
            'quote_date' => $quote->quote_date->toDateString(),
            'valid_until' => $quote->valid_until->toDateString(),
            'expired' => $quote->isExpired(),
            'language' => $quote->language,
            'company' => $company,
            'customer' => $quote->customer,
            'delivery_address' => $quote->delivery_same ? null : $quote->delivery_address,
            'reference' => $quote->reference,
            'plan' => self::planInfo($quote),
            'intro' => $quote->intro,
            'terms' => $quote->terms,
            'layout' => $quote->layout,
            'lines' => array_values(array_map(static fn (QuoteLine $line): array => self::line($line, false, ! $totalOnly || $line->optional), $quote->lines->all())),
            'sections' => self::sections($quote->vat_breakdown['sections'] ?? []),
            'discount_type' => $quote->discount_type,
            'discount_bp' => $quote->discount_bp,
            'discount_note' => $quote->discount_note,
            'subtotal_cents' => $quote->subtotal_cents,
            'discount_total_cents' => $quote->discount_total_cents,
            'excl_cents' => $quote->excl_cents,
            'vat_cents' => $quote->vat_cents,
            'total_cents' => $quote->total_cents,
            'vat' => $quote->vat_breakdown['vat'] ?? [],
            'vat_reverse_charge' => $quote->vat_reverse_charge,
            'deposit_amount_cents' => QuoteBook::depositAmount($quote),
            'payment_days' => $quote->payment_days,
            'version' => QuoteBook::version($quote),
            'can_respond' => $quote->status === Quote::SENT && $acceptance === null && ! $quote->isExpired(),
            'acceptance' => $acceptance === null ? null : [
                'answer' => is_string($acceptance['answer'] ?? null) ? $acceptance['answer'] : '',
                'name' => is_string($acceptance['name'] ?? null) ? $acceptance['name'] : '',
                'at' => is_string($acceptance['at'] ?? null) ? $acceptance['at'] : null,
                'reason' => is_string($acceptance['reason'] ?? null) ? $acceptance['reason'] : null,
                'total_cents' => is_int($acceptance['total_cents'] ?? null) ? $acceptance['total_cents'] : $quote->total_cents,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function line(QuoteLine $line, bool $internal, bool $withPrice): array
    {
        $data = [
            'id' => $line->id,
            'key' => $line->line_key,
            'section' => $line->section,
            'section_label' => Quote::SECTIONS[$line->section] ?? $line->section,
            'article_id' => $line->article_id,
            'code' => $line->code,
            'description' => $line->description,
            'quantity' => InvoiceData::quantity($line->quantity_hundredths),
            'unit' => $line->unit,
            'unit_price_cents' => $withPrice ? $line->unit_price_cents : null,
            'discount_type' => $withPrice ? $line->discount_type : null,
            'discount_bp' => $withPrice ? $line->discount_bp : null,
            'discount_cents' => $withPrice ? $line->discount_cents : null,
            'net_unit_price_cents' => $withPrice ? $line->netUnitPriceCents() : null,
            'amount_cents' => $withPrice ? $line->amount_cents : null,
            'vat_rate' => $line->vat_rate,
            'optional' => $line->optional,
            'selected' => $line->selected,
        ];
        if ($internal) {
            $data['note'] = $line->note;
            $data['note_checked'] = $line->note_checked;
        } else {
            unset($data['id'], $data['article_id']);
        }

        return $data;
    }

    /**
     * @param  list<array{section: string, amount_cents: int}>  $sections
     * @return list<array{section: string, label: string, amount_cents: int}>
     */
    public static function sections(array $sections): array
    {
        return array_map(static fn (array $row): array => ['section' => $row['section'], 'label' => Quote::SECTIONS[$row['section']] ?? $row['section'], 'amount_cents' => $row['amount_cents']], $sections);
    }

    /**
     * The design line of the public quote: title, lawn area, sprinklers and zones of the linked plan, nothing else of the
     * plan (no drawing, address or customer). Null without a plan or when the plan is gone.
     *
     * @return array{title: string|null, lawn_m2: float, sprinklers: int, zones: int}|null
     */
    private static function planInfo(Quote $quote): ?array
    {
        if ($quote->plan_id === null) {
            return null;
        }
        $plan = Plan::query()->whereKey($quote->plan_id)->first(['id', 'tenant_id', 'data']);
        if ($plan === null || $plan->data === []) {
            return null;
        }
        $summary = PlanSummary::ofData($plan->data);

        return ['title' => $quote->plan_title, 'lawn_m2' => $summary['m2ByType']['lawn'] ?? 0.0, 'sprinklers' => $summary['sprinklers'], 'zones' => $summary['zones']];
    }
}
