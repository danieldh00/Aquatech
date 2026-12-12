<?php

namespace App\Domains\Invoices\Payments;

use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\Reminders\InvoiceReminder;
use App\Domains\Invoices\Reminders\PaymentReminderSettings;
use App\Domains\Settings\Legacy\ParkedSettings;
use App\Domains\Settings\Settings;
use App\Support\Legacy\LegacySchema;
use App\Support\Tenancy\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Takes over the online invoice payments, the sent payment reminders and the reminder settings of the old app
 * (ADR 0053). The old database is only read; rows keep their id; amounts in euros become cents. Only rows of invoices
 * that are here (facturen:import-oud) come along. Safe to run again: a row that is already here is left alone, and
 * the settings are only written when this app has none of its own yet.
 */
final class LegacyInvoicePaymentsImport
{
    /** Old payment states that exist here; anything else is skipped. */
    private const array PAYMENT_STATES = ['open', 'betaald', 'mislukt', 'teruggezet'];

    /** The mail texts of the old app per step (Beheer > Mail-opmaak). */
    private const array MAIL_TYPES = ['herinnering' => 'factuur_herinnering', 'aanmaning' => 'factuur_aanmaning', 'laatste_aanmaning' => 'factuur_laatste_aanmaning'];

    public function __construct(
        private readonly ParkedSettings $parked,
        private readonly PaymentReminderSettings $settings,
        private readonly Settings $appSettings,
        private readonly Tenancy $tenancy,
    ) {}

    /**
     * @return array<string, int>
     */
    public function run(LegacySchema $legacy, bool $dryRun = false): array
    {
        $counts = ['payments_created' => 0, 'payments_existing' => 0, 'payments_skipped' => 0, 'reminders_created' => 0, 'reminders_existing' => 0, 'reminders_skipped' => 0, 'settings' => 0];
        $tenant = $legacy->mainTenantId();
        $here = $this->tenancy->id();

        DB::beginTransaction();
        try {
            $invoices = Invoice::query()->pluck('id')->flip()->all();
            if ($legacy->has('invoice_payments')) {
                $known = InvoicePayment::query()->pluck('id')->flip()->all();
                $rows = $legacy->table('invoice_payments')->where('tenant_id', $tenant)
                    ->select(['id', 'invoice_id', 'mollie_id', 'status', 'amount', 'checkout_url', 'method', 'mode', 'created_at', 'paid_at'])->orderBy('created_at')->get();
                foreach ($rows as $row) {
                    $id = self::str($row->id);
                    if (isset($known[$id])) {
                        $counts['payments_existing']++;

                        continue;
                    }
                    $cents = (int) round(self::num($row->amount) * 100);
                    if (! isset($invoices[self::str($row->invoice_id)]) || ! in_array($row->status, self::PAYMENT_STATES, true) || $cents <= 0
                        || ! MollieInvoiceGateway::validId(self::str($row->mollie_id))) {
                        $counts['payments_skipped']++;

                        continue;
                    }
                    $checkout = is_string($row->checkout_url) && str_starts_with($row->checkout_url, 'https://') ? mb_substr($row->checkout_url, 0, 500) : null;
                    $counts['payments_created'] += DB::table('invoice_payments')->insertOrIgnore([
                        'id' => $id, 'tenant_id' => $here, 'invoice_id' => self::str($row->invoice_id), 'provider_id' => self::str($row->mollie_id),
                        'status' => $row->status, 'amount_cents' => $cents, 'checkout_url' => $checkout,
                        'method' => self::short($row->method, 40), 'mode' => self::short($row->mode, 10),
                        'paid_at' => self::time($row->paid_at), 'created_at' => self::time($row->created_at) ?? now(), 'updated_at' => now(),
                    ]);
                }
            }
            if ($legacy->has('invoice_reminders')) {
                $known = InvoiceReminder::query()->pluck('id')->flip()->all();
                $rows = $legacy->table('invoice_reminders')->where('tenant_id', $tenant)
                    ->select(['id', 'invoice_id', 'step_key', 'status', 'sent_at', 'sent_to', 'reason', 'days_overdue'])->orderBy('sent_at')->get();
                foreach ($rows as $row) {
                    $id = self::str($row->id);
                    if (isset($known[$id])) {
                        $counts['reminders_existing']++;

                        continue;
                    }
                    if (! isset($invoices[self::str($row->invoice_id)]) || ! isset(PaymentReminderSettings::STEPS[self::str($row->step_key)])) {
                        $counts['reminders_skipped']++;

                        continue;
                    }
                    // A claim that never finished in the old app ('verzenden'): not sure the mail arrived.
                    $interrupted = $row->status === 'verzenden';
                    $counts['reminders_created'] += DB::table('invoice_reminders')->insertOrIgnore([
                        'id' => $id, 'tenant_id' => $here, 'invoice_id' => self::str($row->invoice_id), 'step_key' => self::str($row->step_key),
                        'status' => $interrupted ? InvoiceReminder::FAILED : ($row->status === 'overgeslagen' ? InvoiceReminder::SKIPPED : InvoiceReminder::SENT),
                        'sent_at' => self::time($row->sent_at) ?? now(), 'sent_to' => self::short($row->sent_to, 254),
                        'reason' => $interrupted ? 'Onderbroken tijdens het versturen in de oude app: niet zeker of de mail is aangekomen.' : self::short($row->reason, 300),
                        'days_overdue' => max(0, min(32767, (int) self::num($row->days_overdue))),
                    ]);
                }
            }
            $counts['settings'] = $this->settingsFromArchive();
            $dryRun ? DB::rollBack() : DB::commit();
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }

        return $counts;
    }

    /** Steps and days from the old `paymentReminders`, texts from the old mail layout; only when nothing is set here yet. */
    private function settingsFromArchive(): int
    {
        $old = $this->parked->value('paymentReminders');
        $layout = $this->parked->value('mailLayout');
        $templates = is_array($layout) && is_array($layout['templates'] ?? null) ? $layout['templates'] : [];
        if ((! is_array($old) && $templates === []) || $this->settingsStored()) {
            return 0;
        }
        $oldSteps = is_array($old) && is_array($old['steps'] ?? null) ? $old['steps'] : [];
        $steps = [];
        foreach (self::MAIL_TYPES as $key => $type) {
            $step = collect($oldSteps)->first(static fn (mixed $item): bool => is_array($item) && ($item['key'] ?? null) === $key);
            $template = is_array($templates[$type] ?? null) ? $templates[$type] : [];
            $steps[] = [
                'key' => $key,
                ...(is_array($step) && array_key_exists('enabled', $step) ? ['enabled' => $step['enabled'] === true] : []),
                ...(is_array($step) && is_numeric($step['days'] ?? null) ? ['days' => (int) $step['days']] : []),
                'subject' => is_string($template['subject'] ?? null) ? $template['subject'] : null,
                'text' => is_string($template['body'] ?? null) ? $template['body'] : null,
            ];
        }
        $this->settings->save(['stop_after_days' => is_array($old) && is_numeric($old['stopAfterDays'] ?? null) ? (int) $old['stopAfterDays'] : 0, 'steps' => $steps]);

        return 1;
    }

    private function settingsStored(): bool
    {
        return $this->appSettings->isStored(PaymentReminderSettings::SETTING);
    }

    /** A scalar from the old row as text; anything else is empty. */
    private static function str(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    /** A number from the old row; anything else is zero. */
    private static function num(mixed $value): float
    {
        return is_numeric($value) ? (float) $value : 0.0;
    }

    private static function short(mixed $value, int $length): ?string
    {
        return is_string($value) && trim($value) !== '' ? mb_substr(trim($value), 0, $length) : null;
    }

    private static function time(mixed $value): ?CarbonImmutable
    {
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
