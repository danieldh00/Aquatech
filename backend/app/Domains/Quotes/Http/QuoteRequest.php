<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Invoices\Http\InvoiceRequest;
use App\Domains\Invoices\InvoiceMath;
use App\Domains\Quotes\Installation\InstallationInput;
use App\Domains\Quotes\Instalments\PaymentSchedules;
use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteBook;
use App\Domains\Team\SensitiveData;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The content of a quote as the editor sends it: customer, dates, texts, discount, deposit and lines. Quantity as
 * decimal text with at most two decimals, money in cents, percentages in basis points. Totals are never input
 * (ADR 0016).
 *
 * @phpstan-import-type Draft from QuoteBook
 */
class QuoteRequest extends FormRequest
{
    /** Over all posts together: every part costs a dozen rules, so this is checked before the rules run. */
    private const int MAX_ALL_PARTS = 2000;

    /**
     * @throws ValidationException
     */
    protected function prepareForValidation(): void
    {
        $count = 0;
        $lines = $this->input('lines');
        foreach (is_array($lines) ? $lines : [] as $line) {
            $post = is_array($line) ? ($line['post'] ?? null) : null;
            $parts = is_array($post) ? ($post['parts'] ?? null) : null;
            $count += is_array($parts) ? count($parts) : 0;
        }
        if ($count > self::MAX_ALL_PARTS) {
            throw ValidationException::withMessages(['lines' => 'Een offerte kan hooguit '.self::MAX_ALL_PARTS.' onderdelen hebben.']);
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $rules = [
            'kind' => ['nullable', Rule::in(array_keys(Quote::KINDS))],
            'installation' => ['nullable', 'array:hourly_rate_cents,correction_bp,workshop_minutes_hundredths,travel,own_crew,unplaced'],
            'installation.hourly_rate_cents' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'installation.correction_bp' => ['nullable', 'integer', 'min:-10000', 'max:100000'],
            'installation.workshop_minutes_hundredths' => ['nullable', 'integer', 'min:0', 'max:'.InstallationInput::MAX_MINUTES],
            'installation.travel' => ['nullable', 'array:mode,km_hundredths,minutes_hundredths,manual,installers,days,vans'],
            'installation.travel.mode' => ['nullable', Rule::in(['verdelen', 'regel', 'niet'])],
            'installation.travel.km_hundredths' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'installation.travel.minutes_hundredths' => ['nullable', 'integer', 'min:0', 'max:288000'],
            'installation.travel.manual' => ['nullable', 'boolean'],
            'installation.travel.installers' => ['nullable', 'integer', 'min:1', 'max:20'],
            'installation.travel.days' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'installation.travel.vans' => ['nullable', 'integer', 'min:0', 'max:20'],
            'installation.own_crew' => ['nullable', 'array:helpers,companies'],
            'installation.own_crew.helpers' => ['nullable', 'array', 'max:'.InstallationInput::MAX_CREW],
            'installation.own_crew.helpers.*' => ['array:key,name,cost_rate_cents,tempo_pct,days'],
            'installation.own_crew.helpers.*.name' => ['required', 'string', 'max:80'],
            'installation.own_crew.helpers.*.key' => ['nullable', 'string', 'max:40'],
            'installation.own_crew.helpers.*.cost_rate_cents' => ['required', 'integer', 'min:0', 'max:10000000'],
            'installation.own_crew.helpers.*.tempo_pct' => ['required', 'integer', 'min:0', 'max:100'],
            'installation.own_crew.helpers.*.days' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'installation.own_crew.companies' => ['nullable', 'array', 'max:'.InstallationInput::MAX_CREW],
            'installation.own_crew.companies.*' => ['array:key,name,hourly,amount_cents,hours_hundredths,travel_cents'],
            'installation.own_crew.companies.*.name' => ['required', 'string', 'max:80'],
            'installation.own_crew.companies.*.key' => ['nullable', 'string', 'max:40'],
            'installation.own_crew.companies.*.hourly' => ['required', 'boolean'],
            'installation.own_crew.companies.*.amount_cents' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'installation.own_crew.companies.*.hours_hundredths' => ['required', 'integer', 'min:0', 'max:1000000'],
            'installation.own_crew.companies.*.travel_cents' => ['required', 'integer', 'min:0', 'max:100000000'],
            ...self::partRules('installation.unplaced'),
            'customer_id' => ['nullable', 'uuid'],
            'title' => ['nullable', 'string', 'max:200'],
            'quote_date' => ['nullable', 'date_format:Y-m-d'],
            'valid_until' => ['nullable', 'date_format:Y-m-d'],
            'reference' => ['nullable', 'string', 'max:120'],
            'customer' => ['nullable', 'array:name,contact,address,email,phone,vat_number'],
            'customer.name' => ['nullable', 'string', 'max:200'],
            'customer.contact' => ['nullable', 'string', 'max:200'],
            'customer.address' => ['nullable', 'string', 'max:400'],
            'customer.email' => ['nullable', 'email:rfc', 'max:200'],
            'customer.phone' => ['nullable', 'string', 'max:40'],
            'customer.vat_number' => ['nullable', 'string', 'max:30'],
            'delivery_same' => ['nullable', 'boolean'],
            'delivery_address' => ['nullable', 'string', 'max:400'],
            'intro' => ['nullable', 'string', 'max:4000'],
            'terms' => ['nullable', 'string', 'max:6000'],
            'internal_note' => ['nullable', 'string', 'max:2000'],
            'discount_type' => ['nullable', Rule::in(['pct', 'amount'])],
            'discount_bp' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'discount_cents' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'discount_note' => ['nullable', 'string', 'max:120'],
            'payment_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'language' => ['nullable', Rule::in(['nl', 'en'])],
            'vat_reverse_charge' => ['nullable', 'boolean'],
            'layout' => ['nullable', Rule::in(['specificatie', 'totaal'])],
            'deposit' => ['nullable', 'array:on,type,bp,cents'],
            'deposit.on' => ['nullable', 'boolean'],
            'deposit.type' => ['nullable', Rule::in(['pct', 'amount'])],
            // The range counts only while the percentage does; else the field holds what the screen left in it.
            'deposit.bp' => ['nullable', 'integer', ...($this->boolean('deposit.on') && $this->input('deposit.type') !== 'amount' ? ['min:'.QuoteBook::MIN_DEPOSIT_BP, 'max:'.QuoteBook::MAX_DEPOSIT_BP] : ['min:0', 'max:10000'])],
            'deposit.cents' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'payment_plan' => ['nullable', 'array:schedule,method,rows'],
            'payment_plan.schedule' => ['nullable', 'string', 'max:80'],
            'payment_plan.method' => ['nullable', Rule::in(PaymentSchedules::METHODS)],
            ...PaymentPlanRules::rows('payment_plan.rows', 'nullable'),
            'plan_id' => ['nullable', 'uuid'],
            'plan_title' => ['nullable', 'string', 'max:200'],
            'lines' => ['present', 'array', 'max:'.QuoteBook::MAX_LINES],
            'lines.*' => ['array:key,article_id,code,description,quantity,unit,unit_price_cents,discount_type,discount_bp,discount_cents,vat_rate,section,optional,selected,note,note_checked,price_manual,minutes_hundredths,time_manual,prefab,post'],
            'lines.*.key' => ['nullable', 'string', 'max:40'],
            'lines.*.article_id' => ['nullable', 'uuid'],
            'lines.*.code' => ['nullable', 'string', 'max:40'],
            'lines.*.description' => ['required', 'string', 'max:500'],
            'lines.*.quantity' => ['required', 'regex:'.InvoiceRequest::QUANTITY],
            'lines.*.unit' => ['nullable', 'string', 'max:12'],
            'lines.*.unit_price_cents' => ['required', 'integer', 'min:-1000000000', 'max:1000000000'],
            'lines.*.discount_type' => ['nullable', Rule::in(['pct', 'amount'])],
            'lines.*.discount_bp' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'lines.*.discount_cents' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'lines.*.vat_rate' => ['required', 'integer', Rule::in(InvoiceMath::VAT_RATES)],
            'lines.*.section' => ['required', Rule::in(array_keys(Quote::SECTIONS))],
            'lines.*.optional' => ['nullable', 'boolean'],
            'lines.*.selected' => ['nullable', 'boolean'],
            'lines.*.note' => ['nullable', 'string', 'max:300'],
            'lines.*.note_checked' => ['nullable', 'boolean'],
            'lines.*.price_manual' => ['nullable', 'boolean'],
            'lines.*.minutes_hundredths' => ['nullable', 'integer', 'min:0', 'max:'.InstallationInput::MAX_MINUTES],
            'lines.*.time_manual' => ['nullable', 'boolean'],
            'lines.*.prefab' => ['nullable', 'boolean:strict'],
            'lines.*.post' => ['nullable', 'array:kind,situation,situation_text,quantity,unit,unit_minutes_hundredths,expected_minutes_hundredths,expected_basis_hundredths,reason,amount_cents,links,parts,choices,time_choice,rows,show_contents'],
            'lines.*.post.show_contents' => ['nullable', 'boolean:strict'],
            'lines.*.post.kind' => ['nullable', Rule::in(['materiaal_werk', 'werk'])],
            'lines.*.post.situation' => ['nullable', Rule::in(array_keys(InstallationInput::SITUATIONS))],
            'lines.*.post.situation_text' => ['nullable', 'string', 'max:300'],
            'lines.*.post.quantity' => ['nullable', 'regex:'.InvoiceRequest::QUANTITY],
            'lines.*.post.unit' => ['nullable', 'string', 'max:12'],
            'lines.*.post.unit_minutes_hundredths' => ['nullable', 'integer', 'min:0', 'max:'.InstallationInput::MAX_MINUTES],
            'lines.*.post.expected_minutes_hundredths' => ['nullable', 'integer', 'min:0', 'max:'.InstallationInput::MAX_MINUTES],
            'lines.*.post.expected_basis_hundredths' => ['nullable', 'integer', 'min:0', 'max:'.InstallationInput::MAX_MINUTES],
            'lines.*.post.reason' => ['nullable', 'string', 'max:300'],
            'lines.*.post.amount_cents' => ['nullable', 'integer', 'min:-1000000000', 'max:1000000000'],
            'lines.*.post.links' => ['nullable', 'array', 'max:'.QuoteBook::MAX_LINES],
            'lines.*.post.links.*' => ['string', 'max:40'],
            ...self::partRules('lines.*.post.parts'),
            ...self::choiceRules('lines.*.post'),
            'lines.*.post.rows' => ['nullable', 'array', 'max:'.InstallationInput::MAX_ROWS],
            'lines.*.post.rows.*' => ['array:key,quantity_hundredths'],
            'lines.*.post.rows.*.key' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9_-]+$/'],
            'lines.*.post.rows.*.quantity_hundredths' => ['required', 'integer', 'min:0', 'max:100000000'],
        ];

        // What someone does not see, that person does not change: the crew stays as it is stored.
        return array_filter($rules, fn (string $name): bool => ! str_starts_with($name, 'installation.own_crew') || ! SensitiveData::hides(SensitiveData::COSTING, $this->user()), ARRAY_FILTER_USE_KEY);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $range = 'Vul een aanbetaling in van '.intdiv(QuoteBook::MIN_DEPOSIT_BP, 100).' tot en met '.intdiv(QuoteBook::MAX_DEPOSIT_BP, 100).'%.';

        return ['deposit.bp.min' => $range, 'deposit.bp.max' => $range];
    }

    /**
     * The rules of a list of parts: the articles, costs and hours behind a post, or not placed yet.
     *
     * @return array<string, list<mixed>>
     */
    public static function partRules(string $list, int $max = InstallationInput::MAX_PARTS): array
    {
        return [
            $list => ['nullable', 'array', 'max:'.$max],
            $list.'.*' => ['array:key,kind,article_id,code,description,quantity,unit,unit_price_cents,price_manual,minutes_hundredths,time_manual,note,plan_key,row,choice,per_unit_hundredths,hidden,prefab'],
            $list.'.*.key' => ['nullable', 'string', 'max:40'],
            $list.'.*.kind' => ['required', Rule::in(['artikel', 'kosten', 'arbeid'])],
            $list.'.*.article_id' => ['nullable', 'uuid'],
            $list.'.*.code' => ['nullable', 'string', 'max:40'],
            $list.'.*.description' => ['required', 'string', 'max:500'],
            $list.'.*.quantity' => ['required', 'regex:'.InvoiceRequest::QUANTITY],
            $list.'.*.unit' => ['nullable', 'string', 'max:12'],
            $list.'.*.unit_price_cents' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            $list.'.*.price_manual' => ['nullable', 'boolean'],
            $list.'.*.minutes_hundredths' => ['nullable', 'integer', 'min:0', 'max:'.InstallationInput::MAX_MINUTES],
            $list.'.*.time_manual' => ['nullable', 'boolean'],
            $list.'.*.note' => ['nullable', 'string', 'max:300'],
            $list.'.*.plan_key' => ['nullable', 'string', 'max:80'],
            $list.'.*.row' => ['nullable', 'string', 'max:40'],
            $list.'.*.choice' => ['nullable', 'string', 'max:40'],
            $list.'.*.hidden' => ['nullable', 'boolean:strict'],
            $list.'.*.prefab' => ['nullable', 'boolean:strict'],
            $list.'.*.per_unit_hundredths' => ['nullable', 'integer', 'min:0', 'max:100000000'],
        ];
    }

    /**
     * The rules of the choice fields of a template, or of the post made with it (Melding: TAK-0367).
     *
     * @return array<string, list<mixed>>
     */
    public static function choiceRules(string $owner): array
    {
        $list = $owner.'.choices';

        return [
            $list => ['nullable', 'array', 'max:'.InstallationInput::MAX_CHOICES],
            $list.'.*' => ['array:key,name,category_id,article_ids,default_article_id,quantity_hundredths'],
            $list.'.*.key' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9_-]+$/'],
            $list.'.*.name' => ['required', 'string', 'max:60'],
            $list.'.*.category_id' => ['nullable', 'uuid'],
            $list.'.*.article_ids' => ['nullable', 'array', 'max:'.InstallationInput::MAX_CHOICE_ARTICLES],
            $list.'.*.article_ids.*' => ['uuid'],
            $list.'.*.default_article_id' => ['nullable', 'uuid'],
            $list.'.*.quantity_hundredths' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            $owner.'.time_choice' => ['nullable', 'string', 'max:40'],
        ];
    }

    /**
     * A list of parts with the quantity as a whole number in hundredths.
     *
     * @return list<array<array-key, mixed>>
     */
    public static function parts(mixed $raw): array
    {
        $parts = [];
        foreach (is_array($raw) ? $raw : [] as $part) {
            if (is_array($part)) {
                $parts[] = [...$part, 'quantity_hundredths' => InvoiceRequest::hundredths((string) self::text($part['quantity'] ?? '0'))];
            }
        }

        return $parts;
    }

    /**
     * The validated input as a draft for QuoteBook.
     *
     * @return Draft
     */
    public function draft(): array
    {
        /** @var array<string, mixed> $input */
        $input = $this->validated();
        $lines = [];
        foreach (is_array($input['lines'] ?? null) ? $input['lines'] : [] as $line) {
            if (! is_array($line)) {
                continue;
            }
            $lines[] = [
                'key' => self::text($line['key'] ?? null),
                'article_id' => self::text($line['article_id'] ?? null),
                'code' => self::text($line['code'] ?? null),
                'description' => (string) self::text($line['description'] ?? null),
                'quantity_hundredths' => InvoiceRequest::hundredths((string) self::text($line['quantity'] ?? '0')),
                'unit' => self::text($line['unit'] ?? null),
                'unit_price_cents' => is_int($line['unit_price_cents'] ?? null) ? $line['unit_price_cents'] : 0,
                'discount_type' => self::text($line['discount_type'] ?? null),
                'discount_bp' => is_int($line['discount_bp'] ?? null) ? $line['discount_bp'] : 0,
                'discount_cents' => is_int($line['discount_cents'] ?? null) ? $line['discount_cents'] : 0,
                'vat_rate' => is_int($line['vat_rate'] ?? null) ? $line['vat_rate'] : 21,
                'section' => self::text($line['section'] ?? null) ?? 'materiaal',
                'optional' => (bool) ($line['optional'] ?? false),
                'selected' => (bool) ($line['selected'] ?? false),
                'note' => self::text($line['note'] ?? null),
                'note_checked' => (bool) ($line['note_checked'] ?? false),
                'price_manual' => (bool) ($line['price_manual'] ?? true),
                'minutes_hundredths' => is_int($line['minutes_hundredths'] ?? null) ? $line['minutes_hundredths'] : null,
                'time_manual' => (bool) ($line['time_manual'] ?? false),
                'prefab' => (bool) ($line['prefab'] ?? false),
                'post' => is_array($line['post'] ?? null) ? [
                    ...$line['post'],
                    'quantity_hundredths' => is_string($line['post']['quantity'] ?? null) ? InvoiceRequest::hundredths($line['post']['quantity']) : null,
                    'parts' => self::parts($line['post']['parts'] ?? null),
                ] : null,
            ];
        }
        $customer = [];
        foreach (array_keys(QuoteBook::CUSTOMER_FIELDS) as $field) {
            $customer[$field] = self::text(is_array($input['customer'] ?? null) ? ($input['customer'][$field] ?? null) : null);
        }
        $deposit = is_array($input['deposit'] ?? null) ? $input['deposit'] : [];
        $draft = [
            'customer_id' => self::text($input['customer_id'] ?? null),
            'title' => self::text($input['title'] ?? null),
            'quote_date' => self::text($input['quote_date'] ?? null),
            'valid_until' => self::text($input['valid_until'] ?? null),
            'reference' => self::text($input['reference'] ?? null),
            'customer' => $customer,
            'delivery_same' => ($input['delivery_same'] ?? true) !== false,
            'delivery_address' => self::text($input['delivery_address'] ?? null),
            'internal_note' => self::text($input['internal_note'] ?? null),
            'discount_type' => self::text($input['discount_type'] ?? null),
            'discount_bp' => is_int($input['discount_bp'] ?? null) ? $input['discount_bp'] : 0,
            'discount_cents' => is_int($input['discount_cents'] ?? null) ? $input['discount_cents'] : 0,
            'discount_note' => self::text($input['discount_note'] ?? null),
            'payment_days' => is_int($input['payment_days'] ?? null) ? $input['payment_days'] : null,
            'language' => self::text($input['language'] ?? null),
            'vat_reverse_charge' => (bool) ($input['vat_reverse_charge'] ?? false),
            'layout' => self::text($input['layout'] ?? null),
            'deposit_on' => (bool) ($deposit['on'] ?? false),
            'deposit_type' => self::text($deposit['type'] ?? null),
            'deposit_bp' => is_int($deposit['bp'] ?? null) ? $deposit['bp'] : null,
            'deposit_cents' => is_int($deposit['cents'] ?? null) ? $deposit['cents'] : null,
            'lines' => $lines,
        ];
        // Intro and terms only when sent: a new quote without them gets the default texts. The plan only when sent: a save without it
        // keeps the plan the quote was made from.
        foreach (['intro', 'terms', 'plan_id', 'plan_title'] as $field) {
            if ($this->has($field)) {
                $draft[$field] = self::text($input[$field] ?? null);
            }
        }

        // Only when sent: without it a new quote gets the default schedule of its kind and an existing one keeps its plan.
        if ($this->has('payment_plan')) {
            $plan = is_array($input['payment_plan'] ?? null) ? $input['payment_plan'] : [];
            $rows = PaymentSchedules::rows($plan['rows'] ?? null);
            $draft['payment_plan'] = $rows === [] ? null : ['schedule' => self::text($plan['schedule'] ?? null), 'method' => self::text($plan['method'] ?? null) ?? PaymentSchedules::TRANSFER, 'rows' => $rows];
        }
        if ($this->filled('kind')) {
            $draft['kind'] = self::text($input['kind'] ?? null);
        }
        if (is_array($input['installation'] ?? null)) {
            // What someone does not see, that person does not change.
            $draft['installation'] = SensitiveData::hides(SensitiveData::COSTING, $this->user()) ? array_diff_key($input['installation'], ['own_crew' => true]) : $input['installation'];
            if (array_key_exists('unplaced', $input['installation'])) {
                $draft['installation']['unplaced'] = self::parts($input['installation']['unplaced']);
            }
        }

        return $draft;
    }

    protected static function text(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }
}
