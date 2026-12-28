<?php

namespace App\Domains\Quotes;

use App\Domains\Invoices\Http\InvoiceData;
use App\Domains\Planner\Plan;
use App\Domains\Planner\PlanDrawing;
use App\Domains\Planner\PlanSummary;
use App\Domains\Quotes\Installation\InstallationCalculator;
use App\Domains\Quotes\Installation\InstallationInput;
use App\Domains\Quotes\Installation\PostContents;
use App\Domains\Quotes\Terms\QuoteTermsFiles;

/**
 * The fields of a quote the API returns (ADR 0070), never the whole model. Quantities as decimal text, money in cents.
 * The public view leaves out everything internal: notes, owner, the link state and, with the layout "totaal", the
 * prices of the fixed lines.
 *
 * @phpstan-import-type QuoteInvoice from \App\Domains\Invoices\QuoteInvoices
 * @phpstan-import-type Drawing from PlanDrawing
 * @phpstan-import-type Post from InstallationInput
 * @phpstan-import-type Part from InstallationInput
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
            'kind' => $quote->kind,
            'kind_label' => Quote::KINDS[$quote->kind] ?? $quote->kind,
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
            'deleted_at' => $quote->deleted_at?->toIso8601ZuluString(),
            'invoiced' => $invoiced,
            'created_at' => $quote->created_at?->toIso8601ZuluString(),
            'updated_at' => $quote->updated_at?->toIso8601ZuluString(),
        ];
    }

    /**
     * @param  array{id: string, name: string}|null  $owner
     * @param  list<QuoteInvoice>  $invoices
     * @param  array<string, mixed>|null  $plan  InstalmentPlans::view()
     * @return array<string, mixed>
     */
    public static function full(Quote $quote, ?array $owner, array $invoices, ?string $link, ?array $plan): array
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
            'payment_plan' => $plan,
            'plan_id' => $quote->plan_id,
            'plan_title' => $quote->plan_title,
            'subtotal_cents' => $quote->subtotal_cents,
            'discount_total_cents' => $quote->discount_total_cents,
            'vat_cents' => $quote->vat_cents,
            'vat' => $quote->vat_breakdown['vat'] ?? [],
            'sections' => self::sections($quote->vat_breakdown['sections'] ?? []),
            'lines' => array_values(array_map(static fn (QuoteLine $line): array => self::line($quote, $line, true), $quote->lines->all())),
            'installation' => self::installation($quote),
            'share' => [
                'active' => $quote->share_hash !== null,
                'url' => $link,
                'shared_at' => $quote->shared_at?->toIso8601ZuluString(),
                'viewed_at' => $quote->viewed_at?->toIso8601ZuluString(),
                'last_viewed_at' => $quote->last_viewed_at?->toIso8601ZuluString(),
                'view_count' => $quote->view_count,
            ],
            'sent_to' => $quote->sent_to,
            'renewal_requested_at' => $quote->renewalRequested() ? $quote->renewal_requested_at?->toIso8601ZuluString() : null,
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
            // False = the customer gets no general terms with this quote (the send dialog warns).
            'terms_file_set' => QuoteTermsFiles::current($quote->kind) !== null,
            'locked' => $quote->isLocked(),
            'invoices' => array_map(static fn (array $invoice): array => [
                'id' => $invoice['id'], 'number' => $invoice['number'], 'status' => $invoice['status'], 'kind' => $invoice['kind'],
                'total_cents' => $invoice['total_cents'], 'deposit' => $invoice['deposit'], 'instalment' => $invoice['instalment'],
            ], $invoices),
            'can_invoice' => $quote->status === Quote::ACCEPTED && ! $hasFull,
            'can_deposit_invoice' => $quote->status === Quote::ACCEPTED && $deposit > 0 && ! $hasDeposit && ! $hasFull,
        ];
    }

    /**
     * What the customer sees through the public link.
     *
     * @param  array<string, bool|string|null>  $company
     * @return array<string, mixed>
     */
    public static function public(Quote $quote, array $company): array
    {
        $acceptance = $quote->acceptance;

        return [
            'number' => $quote->number,
            'kind' => $quote->kind,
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
            'terms_file' => ($file = QuoteTermsFiles::of($quote)) === null ? null : ['name' => $file->name],
            'layout' => $quote->layout,
            'lines' => array_values(array_map(static fn (QuoteLine $line): array => self::line($quote, $line, false), $quote->lines->all())),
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
            'can_request_renewal' => $quote->canRequestRenewal() && ! $quote->renewalRequested(),
            'renewal_requested' => $quote->renewalRequested(),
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
     * One line. The customer sees no price that the layout hides and, with reverse charge, the rate 0; the editor keeps the
     * real rate, for when reverse charge goes off again.
     *
     * @return array<string, mixed>
     */
    private static function line(Quote $quote, QuoteLine $line, bool $internal): array
    {
        $withPrice = $internal || $quote->showsPriceOf($line);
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
            'vat_rate' => $internal ? $line->vat_rate : $quote->vatRateOf($line),
            'optional' => $line->optional,
            'selected' => $line->selected,
            'contents' => PostContents::of($line->installation, $line->description),
        ];
        if ($internal) {
            $data['note'] = $line->note;
            $data['note_checked'] = $line->note_checked;
            $data['price_manual'] = $line->price_manual;
            $data += self::lineWork($line->base_unit_price_cents, $line->unit_price_cents, $line->installation);
            $data['travel_share_cents'] = self::travelShare([
                'quantity_hundredths' => $line->quantity_hundredths, 'unit_price_cents' => $line->unit_price_cents,
                'discount_type' => $line->discount_type, 'discount_bp' => $line->discount_bp, 'discount_cents' => $line->discount_cents,
            ], $line->base_unit_price_cents);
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
     * The design line of the public quote: title, lawn area, sprinklers and zones of the linked plan, never the address or
     * the customer of the plan. The drawing only comes along once the quote was accepted (Melding: TAK-0366). Null without
     * a plan or when the plan is gone.
     *
     * @return array{title: string|null, lawn_m2: float, sprinklers: int, zones: int, drawing: Drawing|null}|null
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

        return ['title' => $quote->plan_title, 'lawn_m2' => $summary['m2ByType']['lawn'] ?? 0.0, 'sprinklers' => $summary['sprinklers'], 'zones' => $summary['zones'], 'drawing' => $quote->status === Quote::ACCEPTED ? PlanDrawing::of($plan->data) : null];
    }

    /**
     * The installation block of an Installatie quote with what the calculation made of it; internal. The crew and its
     * result have names of their own (`own_crew`, `own_crew_result`), which SensitiveData keeps for the right Nacalculatie.
     *
     * @return array<string, mixed>|null
     */
    public static function installation(Quote $quote): ?array
    {
        if ($quote->kind !== Quote::INSTALLATION || $quote->installation === null) {
            return $quote->kind === Quote::INSTALLATION ? [...array_diff_key(InstallationInput::block([]), ['plan' => true]), 'result' => null] : null;
        }
        $result = $quote->installation['result'] ?? null;

        return [
            ...array_diff_key(InstallationInput::block($quote->installation), ['plan' => true]),
            'unplaced' => array_map(self::part(...), InstallationInput::parts($quote->installation['unplaced'] ?? null)),
            'result' => is_array($result) ? ['planning' => InstallationCalculator::planningOf($quote->installation)] + array_intersect_key($result, array_flip([
                'hourly_rate_cents', 'loose', 'normal_minutes_hundredths', 'expected_minutes_hundredths', 'labour_cents', 'missing', 'km_rate_missing', 'unplaced',
                'travel', 'own_crew_result', 'crew_prices',
            ])) : null,
        ];
    }

    /**
     * The share of the travel costs in the amount of a line; `$base` is the price before travel, null without a share.
     *
     * @param  array{quantity_hundredths: int, unit_price_cents: int, discount_type: string, discount_bp: int, discount_cents: int, ...}  $line
     */
    public static function travelShare(array $line, ?int $base): int
    {
        return $base === null ? 0 : LineDiscount::amount($line) - LineDiscount::amount([...$line, 'unit_price_cents' => $base]);
    }

    /** What still waits in "Nog in te delen", in cents. */
    public static function unplacedCents(Quote $quote): int
    {
        $result = $quote->installation['result'] ?? null;
        $amount = is_array($result) && is_array($result['unplaced'] ?? null) ? ($result['unplaced']['amount_cents'] ?? 0) : 0;

        return is_int($amount) ? $amount : 0;
    }

    /**
     * A post for the editor, quantities as decimal text.
     *
     * @param  Post  $post
     * @return array<string, mixed>
     */
    public static function post(array $post): array
    {
        $quantity = $post['quantity_hundredths'];
        unset($post['quantity_hundredths']);

        return [...$post, 'quantity' => $quantity === null ? null : InvoiceData::quantity($quantity), 'parts' => array_map(self::part(...), $post['parts'])];
    }

    /**
     * @param  Part  $part
     * @return array<string, mixed>
     */
    public static function part(array $part): array
    {
        $quantity = $part['quantity_hundredths'];
        unset($part['quantity_hundredths']);

        return [...$part, 'quantity' => InvoiceData::quantity($quantity)];
    }

    /**
     * The internal side of a line of an Installatie quote: the price before travel, the post with its calculation, or the
     * installation time of a material line.
     *
     * @param  array<string, mixed>|null  $installation
     * @return array<string, mixed>
     */
    public static function lineWork(?int $base, int $unit, ?array $installation): array
    {
        $post = $installation['post'] ?? null;

        return [
            'base_unit_price_cents' => $base ?? $unit,
            'minutes_hundredths' => $installation['minutes_hundredths'] ?? null,
            'time_manual' => $installation['time_manual'] ?? false,
            'prefab' => $installation['prefab'] ?? false,
            'post' => is_array($post) ? self::post(InstallationInput::post($post)) : null,
            'calc' => $installation['calc'] ?? null,
        ];
    }
}
