<?php

namespace App\Domains\Quotes;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Invoices\InvoiceMath;
use App\Domains\Klanten\Customer;
use App\Domains\Mail\LegacyMailImport;
use App\Domains\Settings\Settings;
use App\Models\User;
use App\Support\Legacy\LegacyLinks;
use App\Support\Legacy\LegacySchema;
use App\Support\Tenancy\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Copies the quotes of the old app (schema of the old hub) into this database (ADR 0070). The ids, numbers, statuses,
 * answers (with signature) and the links of the customer stay the same: the SHA-256 of an old link is kept, so a link
 * the customer already has keeps working. The token itself is only re-encrypted when the old master key is there
 * (LEGACY_MASTER_KEY_FILE); without it the link works but staff cannot show it again. Amounts (euros) become cents.
 * The totals are computed again; of an answered quote the totals the customer agreed to stay when they differ.
 * The old company profile (`quoteProfile`) and the quote settings come along when they are not here yet.
 *
 * Safe to run again: a quote that is already here (same id) is left alone. A plan that is not here yet leaves the link
 * empty; the plan import fills it (LegacyLinks::restore, Melding: TAK-0199).
 */
final class LegacyQuoteImporter
{
    /** @var array<string, true> ids of the plans that are here (a quote's plan may come later, Melding: TAK-0199) */
    private array $plans = [];

    public function __construct(private readonly ArticleDirectory $articles, private readonly Settings $settings, private readonly Tenancy $tenancy) {}

    /**
     * @return array<string, int>
     */
    public function run(LegacySchema $legacy, string $tenantId, ?string $masterKey, bool $dryRun = false): array
    {
        $counts = ['quotes_created' => 0, 'quotes_existing' => 0, 'lines_created' => 0, 'customer_links_dropped' => 0, 'owners_dropped' => 0,
            'links_kept' => 0, 'links_without_token' => 0, 'totals_kept_old' => 0, 'settings' => 0, 'links_restored' => 0];

        DB::beginTransaction();
        try {
            $this->importSettings($legacy, $tenantId, $counts);
            $existing = Quote::query()->pluck('id')->flip()->all();
            $customers = Customer::query()->pluck('id')->flip()->all();
            $users = User::query()->pluck('id')->flip()->all();
            $this->plans = LegacyLinks::existing('plans', $this->tenancy->id());
            $rows = $legacy->table('quotes')->where('tenant_id', $tenantId)
                ->select(['id', 'tenant_id', 'owner_id', 'plan_id', 'number', 'status', 'title', 'total_excl', 'total_incl', 'data', 'created_at', 'updated_at',
                    'deleted_at', 'customer_id', 'share_hash', 'share_token', 'shared_at', 'viewed_at', 'last_viewed_at', 'view_count', 'sent_at', 'sent_to',
                    'responded_at', 'acceptance', 'archived_at'])
                ->orderBy('created_at')->get();
            foreach ($rows as $row) {
                $id = self::str($row->id);
                if (isset($existing[$id])) {
                    $counts['quotes_existing']++;

                    continue;
                }
                $this->importOne($row, $customers, $users, $masterKey, $counts);
                $counts['quotes_created']++;
            }
            // Invoices and work orders that came over before the quotes get their link now.
            $counts['links_restored'] = LegacyLinks::restore($legacy, $tenantId, $this->tenancy->id());
            $dryRun ? DB::rollBack() : DB::commit();
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }

        return $counts;
    }

    /**
     * The company profile (shared with the invoices) and the quote settings, only when they are not stored here yet.
     *
     * @param  array<string, int>  $counts
     */
    private function importSettings(LegacySchema $legacy, string $tenantId, array &$counts): void
    {
        $profile = $this->oldSetting($legacy, $tenantId, 'quoteProfile');
        if ($profile !== [] && ! $this->settings->isStored('quoteProfile')) {
            $this->settings->set('quoteProfile', $profile);
            $counts['settings']++;
        }
        if ($profile !== [] && ! $this->settings->isStored('quoting')) {
            $this->settings->set('quoting', QuoteSettings::fromOldProfile($profile, $this->oldSetting($legacy, $tenantId, 'depositInvoice')));
            $counts['settings']++;
        }
    }

    /**
     * @return array<array-key, mixed>
     */
    private function oldSetting(LegacySchema $legacy, string $tenantId, string $key): array
    {
        $raw = $legacy->table('settings')->where('tenant_id', $tenantId)->where('key', $key)->value('value');
        $value = is_string($raw) ? json_decode($raw, true) : null;

        return is_array($value) ? $value : [];
    }

    /**
     * @param  array<array-key, int>  $customers
     * @param  array<array-key, int>  $users
     * @param  array<string, int>  $counts
     */
    private function importOne(\stdClass $row, array $customers, array $users, ?string $masterKey, array &$counts): void
    {
        $data = self::json($row->data ?? null);
        $customer = is_array($data['customer'] ?? null) ? $data['customer'] : [];
        $vatShift = is_array($data['vatShift'] ?? null) ? $data['vatShift'] : [];
        $reverse = ($vatShift['on'] ?? false) === true && ($vatShift['status'] ?? '') === 'geldig';
        $status = in_array($row->status ?? '', array_keys(Quote::STATUSES), true) ? (string) $row->status : Quote::DRAFT;

        $rawLines = array_values(array_filter(is_array($data['lines'] ?? null) ? $data['lines'] : [], is_array(...)));
        $codes = array_values(array_filter(array_map(static fn (array $line): string => self::str($line['code'] ?? ''), $rawLines)));
        $known = $codes === [] ? [] : $this->articles->byCodes($codes);
        $lines = [];
        $keys = [];
        foreach ($rawLines as $line) {
            $vat = (int) self::num($line['vat'] ?? 21);
            $code = self::text($line['code'] ?? null, 40);
            $key = self::text($line['id'] ?? null, 40);
            if ($key === null || isset($keys[$key])) {
                $key = Str::lower(Str::random(10));
            }
            $keys[$key] = true;
            $section = self::str($line['section'] ?? '');
            $lines[] = [
                'key' => $key,
                'article_id' => $code !== null ? ($known[mb_strtoupper($code)]['id'] ?? null) : null,
                'code' => $code,
                'description' => self::text($line['description'] ?? null, 500) ?? '-',
                'quantity_hundredths' => (int) round(self::num($line['qty'] ?? 0) * 100),
                'unit' => self::text($line['unit'] ?? null, 12),
                'unit_price_cents' => (int) round(self::num($line['price'] ?? 0) * 100),
                'vat_rate' => in_array($vat, InvoiceMath::VAT_RATES, true) ? $vat : 21,
                'section' => array_key_exists($section, Quote::SECTIONS) ? $section : 'overig',
                'optional' => ($line['optional'] ?? false) === true,
                'selected' => ($line['selected'] ?? false) === true,
                'note' => self::text($line['note'] ?? null, 300),
                'note_checked' => ($line['noteChecked'] ?? false) === true,
            ];
        }
        $discountType = ($data['discountType'] ?? 'pct') === 'amount' ? 'amount' : 'pct';
        $discountBp = $discountType === 'pct' ? max(0, min(10000, (int) round(self::num($data['discountPct'] ?? 0) * 100))) : 0;
        $discountCents = $discountType === 'amount' ? max(0, (int) round(self::num($data['discountAmount'] ?? 0) * 100)) : 0;
        $totals = QuoteMath::totals(array_map(static fn (array $line): array => [...$line, 'vat_rate' => $reverse ? 0 : $line['vat_rate']], $lines),
            $discountType, $discountBp, $discountCents, $reverse);
        $acceptance = $this->acceptance(self::json($row->acceptance ?? null));
        $oldExcl = (int) round(self::num($row->total_excl ?? 0) * 100);
        $oldTotal = (int) round(self::num($row->total_incl ?? 0) * 100);
        $keepOld = $acceptance !== null && ($oldTotal !== $totals['total_cents'] || $oldExcl !== $totals['excl_cents']);
        if ($keepOld) {
            $counts['totals_kept_old']++;
        }
        $customerId = is_string($row->customer_id ?? null) && isset($customers[$row->customer_id]) ? $row->customer_id : null;
        if ($customerId === null && is_string($row->customer_id ?? null) && $row->customer_id !== '') {
            $counts['customer_links_dropped']++;
        }
        $ownerId = is_string($row->owner_id ?? null) && isset($users[$row->owner_id]) ? $row->owner_id : null;
        if ($ownerId === null && is_string($row->owner_id ?? null) && $row->owner_id !== '') {
            $counts['owners_dropped']++;
        }
        $date = self::date($data['date'] ?? null) ?? self::moment($row->created_at ?? null)?->setTimezone('Europe/Amsterdam')->startOfDay() ?? CarbonImmutable::now('Europe/Amsterdam')->startOfDay();
        $validUntil = self::date($data['validUntil'] ?? null) ?? $date->addDays(30);
        $deposit = is_array($data['deposit'] ?? null) ? $data['deposit'] : [];
        $depositType = ($deposit['type'] ?? 'pct') === 'amount' ? 'amount' : 'pct';
        $delivery = is_array($data['delivery'] ?? null) ? $data['delivery'] : [];
        $deliveryAddress = self::text($delivery['address'] ?? null, 400);
        $deliverySame = ($delivery['same'] ?? true) !== false || $deliveryAddress === null;
        $shareHash = self::text($row->share_hash ?? null, 64);
        $sealed = null;
        if ($shareHash !== null) {
            $counts['links_kept']++;
            $token = $masterKey === null || ! is_string($row->share_token ?? null) ? null
                : LegacyMailImport::open($row->share_token, $masterKey, self::str($row->tenant_id).':offertelink:'.self::str($row->id));
            if ($token !== null && hash('sha256', $token) === $shareHash) {
                $sealed = QuoteLink::seal($token);
            } else {
                $counts['links_without_token']++;
            }
        }
        $customerName = self::text($customer['name'] ?? null, 200);

        $quote = new Quote;
        $quote->forceFill([
            'id' => self::str($row->id),
            'number' => self::text($row->number ?? null, 40) ?? 'OUD-'.substr(self::str($row->id), 0, 8),
            'status' => $status,
            'title' => self::text($data['title'] ?? $row->title ?? null, 200) ?? '',
            'owner_id' => $ownerId,
            'customer_id' => $customerId,
            'customer' => [
                'name' => $customerName,
                'contact' => self::text($customer['contact'] ?? null, 200),
                'address' => self::text($customer['address'] ?? null, 400),
                'email' => self::text($customer['email'] ?? null, 200),
                'phone' => self::text($customer['phone'] ?? null, 40),
                'vat_number' => self::text($vatShift['number'] ?? null, 30),
            ],
            'customer_name' => $customerName ?? '',
            'delivery_same' => $deliverySame,
            'delivery_address' => $deliverySame ? null : $deliveryAddress,
            'quote_date' => $date,
            'valid_until' => $validUntil->lessThan($date) ? $date : $validUntil,
            'reference' => self::text($data['reference'] ?? null, 120),
            'intro' => self::text($data['intro'] ?? null, 4000),
            'terms' => self::text($data['terms'] ?? null, 6000),
            'internal_note' => self::text($data['internalNote'] ?? null, 2000),
            'discount_type' => $discountType,
            'discount_bp' => $discountBp,
            'discount_cents' => $discountCents,
            'discount_note' => self::text($data['discountNote'] ?? null, 120),
            'payment_days' => is_numeric($data['paymentDays'] ?? null) ? max(0, min(365, (int) $data['paymentDays'])) : null,
            'language' => ($data['language'] ?? 'nl') === 'en' ? 'en' : 'nl',
            'vat_reverse_charge' => $reverse,
            'layout' => ($data['layout'] ?? 'specificatie') === 'totaal' ? 'totaal' : 'specificatie',
            'deposit_on' => ($deposit['on'] ?? false) === true,
            'deposit_type' => $depositType,
            'deposit_bp' => $depositType === 'pct' ? max(100, min(9000, (int) round(self::num($deposit['pct'] ?? 30) * 100))) : 3000,
            'deposit_cents' => $depositType === 'amount' ? max(0, (int) round(self::num($deposit['amount'] ?? 0) * 100)) : 0,
            'plan_id' => LegacyLinks::keep(strtolower(self::uuid($row->plan_id ?? $data['planId'] ?? null) ?? ''), $this->plans),
            'plan_title' => self::text($data['planTitle'] ?? null, 200),
            'subtotal_cents' => $totals['subtotal_cents'],
            'discount_total_cents' => $totals['discount_total_cents'],
            'excl_cents' => $keepOld ? $oldExcl : $totals['excl_cents'],
            'vat_cents' => $keepOld ? $oldTotal - $oldExcl : $totals['vat_cents'],
            'total_cents' => $keepOld ? $oldTotal : $totals['total_cents'],
            'vat_breakdown' => ['vat' => $totals['vat'], 'sections' => $totals['sections']],
            'share_hash' => $shareHash,
            'share_token_sealed' => $sealed,
            'shared_at' => self::moment($row->shared_at ?? null),
            'viewed_at' => self::moment($row->viewed_at ?? null),
            'last_viewed_at' => self::moment($row->last_viewed_at ?? null),
            'view_count' => max(0, (int) self::num($row->view_count ?? 0)),
            'sent_at' => self::moment($row->sent_at ?? null),
            'sent_to' => self::text($row->sent_to ?? null, 400),
            'followup_count' => max(0, min(2, (int) self::num($row->followup_count ?? 0))),
            'followup_at' => self::moment($row->followup_at ?? null),
            'responded_at' => self::moment($row->responded_at ?? null),
            'acceptance' => $acceptance,
            'archived_at' => self::moment($row->archived_at ?? null),
            'deleted_at' => self::moment($row->deleted_at ?? null),
            'created_at' => self::moment($row->created_at ?? null) ?? CarbonImmutable::now(),
            'updated_at' => self::moment($row->updated_at ?? null) ?? CarbonImmutable::now(),
        ]);
        $quote->timestamps = false;
        $quote->save();

        foreach ($lines as $position => $line) {
            $quoteLine = new QuoteLine;
            $quoteLine->forceFill([
                'quote_id' => $quote->id, 'position' => $position, 'line_key' => $line['key'], 'section' => $line['section'],
                'article_id' => $line['article_id'], 'code' => $line['code'], 'description' => $line['description'],
                'quantity_hundredths' => $line['quantity_hundredths'], 'unit' => $line['unit'], 'unit_price_cents' => $line['unit_price_cents'],
                'amount_cents' => InvoiceMath::lineAmount($line['quantity_hundredths'], $line['unit_price_cents']),
                'vat_rate' => $line['vat_rate'], 'optional' => $line['optional'], 'selected' => $line['selected'],
                'note' => $line['note'], 'note_checked' => $line['note_checked'],
            ])->save();
            $counts['lines_created']++;
        }
    }

    /**
     * The old evidence of an answer in the new form (money in cents, snake_case).
     *
     * @param  array<array-key, mixed>  $old
     * @return array<string, mixed>|null
     */
    private function acceptance(array $old): ?array
    {
        $answer = $old['answer'] ?? null;
        if ($answer !== Quote::ACCEPTED && $answer !== Quote::REJECTED) {
            return null;
        }
        $signature = is_string($old['signature'] ?? null) && QuoteFlow::validSignature($old['signature']) ? $old['signature'] : null;

        return [
            'answer' => $answer,
            'name' => self::text($old['name'] ?? null, 120) ?? '',
            'at' => self::moment($old['at'] ?? null)?->toIso8601ZuluString(),
            'via' => in_array($old['via'] ?? '', ['link', 'medewerker', 'account'], true) ? $old['via'] : 'import',
            'user_id' => self::uuid($old['userId'] ?? null),
            'ip' => self::text($old['ip'] ?? null, 64),
            'user_agent' => self::text($old['userAgent'] ?? null, 300),
            'signature' => $signature,
            'terms_accepted' => ($old['termsAccepted'] ?? false) === true,
            'reason' => self::text($old['reason'] ?? null, 1000),
            'options' => array_values(array_filter(is_array($old['options'] ?? null) ? $old['options'] : [], is_string(...))),
            'excl_cents' => is_numeric($old['totalExcl'] ?? null) ? (int) round((float) $old['totalExcl'] * 100) : null,
            'total_cents' => is_numeric($old['totalIncl'] ?? null) ? (int) round((float) $old['totalIncl'] * 100) : null,
            'payment_days' => is_numeric($old['paymentDays'] ?? null) ? (int) $old['paymentDays'] : null,
            'content_hash' => self::text($old['contentHash'] ?? null, 64),
            'imported' => true,
        ];
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function json(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }
        $decoded = is_string($value) ? json_decode($value, true) : null;

        return is_array($decoded) ? $decoded : [];
    }

    private static function str(mixed $value): string
    {
        return is_string($value) || is_int($value) ? (string) $value : '';
    }

    private static function num(mixed $value): float
    {
        return is_numeric($value) ? (float) $value : 0.0;
    }

    private static function text(mixed $value, int $length): ?string
    {
        if (! is_string($value) && ! is_int($value)) {
            return null;
        }
        $text = mb_substr(trim((string) $value), 0, $length);

        return $text === '' ? null : $text;
    }

    private static function uuid(mixed $value): ?string
    {
        return is_string($value) && Str::isUuid($value) ? $value : null;
    }

    private static function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }
        try {
            return CarbonImmutable::createFromFormat('!Y-m-d', $value, 'Europe/Amsterdam') ?: null;
        } catch (Throwable) {
            return null;
        }
    }

    private static function moment(mixed $value): ?CarbonImmutable
    {
        if ($value instanceof \DateTimeInterface) {
            return CarbonImmutable::instance($value);
        }
        if (! is_string($value) || $value === '') {
            return null;
        }
        try {
            return CarbonImmutable::parse($value);
        } catch (Throwable) {
            return null;
        }
    }
}
