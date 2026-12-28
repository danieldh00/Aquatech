<?php

namespace App\Domains\Invoices\Reminders;

use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\InvoiceSender;
use App\Domains\Invoices\InvoiceSettings;
use App\Domains\Invoices\Payments\InvoicePayments;
use App\Domains\Klanten\CustomerDirectory;
use App\Domains\Mail\MailAccount;
use App\Domains\Quotes\DocumentKind;
use App\Domains\Quotes\Instalments\InstalmentPlans;
use App\Domains\Quotes\Instalments\InstalmentTexts;
use App\Domains\Quotes\Instalments\PaymentSchedules;
use App\Domains\Quotes\Instalments\QuoteInstalment;
use App\Domains\Settings\Modules;
use App\Domains\Webshop\Orders\WebOrder;
use App\Support\Tenancy\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * The hourly round of payment reminders and dunning letters (ADR 0053): which final, unpaid, not credited invoices
 * are past the days of a step. Per invoice and step one row in invoice_reminders, claimed before the mail is queued,
 * so nothing is ever sent twice. A customer with "geen betalingsherinneringen" on the customer card is left alone, and
 * so is an invoice the customer never got (not mailed, not handed over) or one that is paused until a day (TAK-0540).
 * There is no own bookkeeping: a paid or credited invoice simply drops out. Same behaviour as the old app
 * (hub/backend/src/verkoop/payment-reminders.js).
 */
final class PaymentReminders
{
    private const int CANDIDATE_LIMIT = 500;

    private const int MAILS_PER_RUN = 50;

    /** After a mail to an invoice the next one waits at least this long (for instance after the days were changed). */
    private const int MIN_DAYS_BETWEEN_MAILS = 3;

    /** The day the days of a step count from: the due date, or the later day until which this invoice gets no reminder. */
    private const string COUNTS_FROM = 'GREATEST(invoices.due_date, invoices.no_reminder_until)';

    /** The step a reminder of the payment plan counts as. */
    private const string FIRST = 'herinnering';

    public function __construct(
        private readonly PaymentReminderSettings $settings,
        private readonly InvoiceSettings $invoiceSettings,
        private readonly InvoiceSender $sender,
        private readonly InvoicePayments $payments,
        private readonly CustomerDirectory $customers,
        private readonly MailAccount $mail,
        private readonly Modules $modules,
        private readonly Tenancy $tenancy,
        private readonly InstalmentTexts $instalmentTexts,
    ) {}

    /**
     * Sends what is due today. Nothing without the module, mail settings or an IBAN in the company details (the
     * mail would have an empty sentence): the steps stay open until that is fixed.
     *
     * @return array{sent: int, skipped: int}
     */
    public function run(?CarbonImmutable $today = null): array
    {
        $result = ['sent' => 0, 'skipped' => 0];
        if (! $this->modules->isOn(PaymentReminderSettings::MODULE) || $this->mail->source() === 'none') {
            return $result;
        }
        $config = $this->settings->get();
        $active = array_values(array_filter($config['steps'], static fn (array $step): bool => $step['enabled']));
        if ($active === []) {
            return $result;
        }
        if ($this->invoiceSettings->kindsWithIban() === []) {
            Log::warning('Payment reminders are on, but the company details have no IBAN: nothing sent.');

            return $result;
        }
        // As a plain date, like the due date: midnight in Amsterdam is still the day before in UTC, which made every step a day late.
        $today = CarbonImmutable::parse(($today ?? CarbonImmutable::now('Europe/Amsterdam'))->toDateString());
        $newestDue = $today->subDays($active[0]['days'])->toDateString();
        $oldestDue = $today->subDays($config['stop_after_days'])->toDateString();
        $lastKey = $active[array_key_last($active)]['key'];
        $budget = self::MAILS_PER_RUN;
        $cursor = null;
        $cursorDate = '';
        $cursorId = '';

        // Pages with a cursor, so handled or opted-out invoices never crowd out newer ones.
        while ($budget > 0) {
            $candidates = Invoice::query()->select(Invoice::COLUMNS)
                ->where('status', Invoice::FINAL)->where('kind', Invoice::INVOICE)->whereNull('credited_at')->where('total_cents', '>', 0)
                ->whereRaw(Invoice::DELIVERED)->whereRaw(self::COUNTS_FROM.' BETWEEN ? AND ?', [$oldestDue, $newestDue])
                ->when($cursor !== null, fn (Builder $query) => $query->where(fn (Builder $inner) => $inner->where('due_date', '>', $cursorDate)
                    ->orWhere(fn (Builder $same) => $same->where('due_date', $cursorDate)->where('id', '>', $cursorId))))
                ->whereNotExists(fn (QueryBuilder $query) => $query->selectRaw('1')->from('invoice_reminders')
                    ->whereColumn('invoice_reminders.tenant_id', 'invoices.tenant_id')->whereColumn('invoice_reminders.invoice_id', 'invoices.id')
                    ->where('invoice_reminders.step_key', $lastKey))
                ->orderBy('due_date')->orderBy('id')->limit(self::CANDIDATE_LIMIT)->get();
            if ($candidates->isEmpty()) {
                break;
            }
            $last = $candidates->last();
            $cursor = true;
            $cursorDate = $last->due_date->toDateString();
            $cursorId = $last->id;
            $optedOut = $this->customers->withoutReminders(array_values(array_filter($candidates->pluck('customer_id')->all(), 'is_string')));
            $history = InvoiceReminder::query()->select(InvoiceReminder::COLUMNS)->whereIn('invoice_id', $candidates->pluck('id')->all())
                ->orderBy('sent_at')->get()->groupBy('invoice_id');
            $instalments = InstalmentPlans::rowsOf(array_values($candidates->all()));

            foreach ($candidates as $invoice) {
                if ($budget <= 0) {
                    break;
                }
                if ($invoice->customer_id !== null && isset($optedOut[$invoice->customer_id])) {
                    continue;
                }
                $daysOverdue = (int) $invoice->due_date->diffInDays($today);
                $daysWaiting = self::daysWaiting($invoice, $today);
                $due = array_values(array_filter($active, static fn (array $step): bool => $step['days'] <= $daysWaiting
                    // The payment plan of the quote sends the first reminder of this instalment itself (instalments()).
                    && ! ($step['key'] === self::FIRST && ($instalments[$invoice->id] ?? null)?->daysOf(PaymentSchedules::REMINDER) !== null)));
                if ($due === []) {
                    continue;
                }
                if (self::justDelivered($invoice, $today)) {
                    continue;
                }
                $target = $due[array_key_last($due)];
                $done = $history->get($invoice->id, collect());
                if ($done->contains('step_key', $target['key'])) {
                    continue;
                }
                $lastSent = $done->where('status', InvoiceReminder::SENT)->last();
                if ($lastSent instanceof InvoiceReminder && $lastSent->sent_at->diffInDays($today, true) < self::MIN_DAYS_BETWEEN_MAILS) {
                    continue;
                }
                $outcome = $this->remind($invoice, $target, array_slice($due, 0, -1), array_values($done->pluck('step_key')->all()), $daysOverdue);
                if ($outcome === 'sent') {
                    $budget--;
                    $result['sent']++;
                } elseif ($outcome === 'skipped') {
                    $result['skipped']++;
                }
            }
            if ($candidates->count() < self::CANDIDATE_LIMIT) {
                break;
            }
        }

        return $result;
    }

    /**
     * The reminders of the payment plans (ADR 0176): an instalment that is not paid the chosen days after its due date.
     * They are part of the quote, so they also go out while the module with the general steps is off; the same row per
     * invoice keeps the customer from getting both.
     *
     * @return array{sent: int, skipped: int}
     */
    public function instalments(?CarbonImmutable $today = null): array
    {
        $result = ['sent' => 0, 'skipped' => 0];
        if (! $this->modules->isOn('facturen') || $this->mail->source() === 'none' || $this->invoiceSettings->kindsWithIban() === []) {
            return $result;
        }
        // As a plain date, like the due date it is compared with.
        $today = CarbonImmutable::parse(($today ?? CarbonImmutable::now('Europe/Amsterdam'))->toDateString());
        $quotes = static fn (): Builder => QuoteInstalment::query()->select('quote_id')->whereJsonContains('events', [['type' => PaymentSchedules::REMINDER]]);
        $pages = Invoice::query()->select(Invoice::COLUMNS)
            ->where('status', Invoice::FINAL)->where('kind', Invoice::INVOICE)->whereNull('credited_at')->where('total_cents', '>', 0)
            ->whereRaw(Invoice::DELIVERED)
            ->whereRaw(self::COUNTS_FROM.' BETWEEN ? AND ?', [$today->subDays($this->settings->get()['stop_after_days'])->toDateString(), $today->subDay()->toDateString()])
            ->where(static fn (Builder $query): Builder => $query->whereIn('quote_id', $quotes())->orWhereIn('web_order_id', WebOrder::query()->select('id')->whereIn('quote_id', $quotes())))
            ->whereNotIn('id', InvoiceReminder::query()->select('invoice_id'))
            ->lazyById(self::CANDIDATE_LIMIT)->chunk(self::CANDIDATE_LIMIT);
        foreach ($pages as $page) {
            $invoices = array_values($page->all());
            $rows = InstalmentPlans::rowsOf($invoices);
            $optedOut = $this->customers->withoutReminders(array_values(array_filter(array_map(static fn (Invoice $invoice): ?string => $invoice->customer_id, $invoices))));
            foreach ($invoices as $invoice) {
                $days = ($rows[$invoice->id] ?? null)?->daysOf(PaymentSchedules::REMINDER);
                $daysOverdue = (int) $invoice->due_date->diffInDays($today);
                if ($days === null || self::daysWaiting($invoice, $today) < $days || self::justDelivered($invoice, $today) || isset($optedOut[$invoice->customer_id ?? ''])) {
                    continue;
                }
                $outcome = $this->remindInstalment($invoice, $daysOverdue);
                if ($outcome !== 'none') {
                    $result[$outcome]++;
                }
                if ($result['sent'] >= self::MAILS_PER_RUN) {
                    return $result;
                }
            }
        }

        return $result;
    }

    /** Days since the due date, or since the later day until which the office asked for no reminder. */
    private static function daysWaiting(Invoice $invoice, CarbonImmutable $today): int
    {
        $from = $invoice->no_reminder_until !== null && $invoice->no_reminder_until->greaterThan($invoice->due_date) ? $invoice->no_reminder_until : $invoice->due_date;

        return (int) $from->diffInDays($today);
    }

    /** An invoice that reached the customer only just now (sent late, or once more) gets no reminder on top of it. */
    private static function justDelivered(Invoice $invoice, CarbonImmutable $today): bool
    {
        foreach ([$invoice->sent_at, $invoice->handed_over_at] as $moment) {
            if ($moment !== null && $moment->diffInDays($today) < self::MIN_DAYS_BETWEEN_MAILS) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return 'sent'|'skipped'|'none'
     */
    private function remindInstalment(Invoice $invoice, int $daysOverdue): string
    {
        $open = $this->payments->outstanding($invoice);
        $kind = DocumentKind::ofInvoice($invoice);
        if ($open === 0 || $this->invoiceSettings->profile($kind)['iban'] === '') {
            return 'none';
        }
        $to = trim((string) ($invoice->customer['email'] ?? ''));
        if (filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
            return $this->claim($invoice, self::FIRST, InvoiceReminder::SKIPPED, null, 'Geen geldig e-mailadres van de klant.', $daysOverdue) !== null ? 'skipped' : 'none';
        }
        $values = [...$this->sender->values($invoice), 'bedrag' => InvoiceSender::amount($open, $invoice->language === 'en' ? 'en' : 'nl')];
        $mail = $this->instalmentTexts->mail(InstalmentTexts::REMINDER, $invoice, $open, $values);
        $reminderId = $mail === null ? null : $this->claim($invoice, self::FIRST, InvoiceReminder::SENT, $to, null, $daysOverdue);

        return $mail !== null && $reminderId !== null && $this->queue($invoice, $reminderId, $to, $mail['subject'], $mail['text'], $kind) ? 'sent' : 'none';
    }

    /** Queues a claimed reminder; when that fails the step is given back and the next round tries again. */
    private function queue(Invoice $invoice, string $reminderId, string $to, string $subject, string $text, string $kind): bool
    {
        try {
            $replyTo = $this->invoiceSettings->profile($kind)['email'];
            Mail::to($to)->queue((new PaymentReminderMail($reminderId, $invoice->id, $subject, $text, filter_var($replyTo, FILTER_VALIDATE_EMAIL) !== false ? $replyTo : null))->forKind($kind));

            return true;
        } catch (Throwable $error) {
            InvoiceReminder::query()->whereKey($reminderId)->delete();
            Log::error('Payment reminder not queued', ['invoice' => $invoice->number, 'error' => $error::class]);

            return false;
        }
    }

    /**
     * The steps of one invoice, oldest first, for the invoice card.
     *
     * @return list<array{step_key: string, title: string, status: string, sent_at: string, sent_to: string|null, reason: string|null, days_overdue: int}>
     */
    public static function history(string $invoiceId): array
    {
        $order = array_flip(array_keys(PaymentReminderSettings::STEPS));

        return array_values(InvoiceReminder::query()->select(InvoiceReminder::COLUMNS)->where('invoice_id', $invoiceId)->get()
            ->sortBy([['sent_at', 'asc'], static fn (InvoiceReminder $left, InvoiceReminder $right): int => ($order[$left->step_key] ?? 9) <=> ($order[$right->step_key] ?? 9)])
            ->map(static fn (InvoiceReminder $reminder): array => [
                'step_key' => $reminder->step_key, 'title' => PaymentReminderSettings::title($reminder->step_key), 'status' => $reminder->status,
                'sent_at' => $reminder->sent_at->toIso8601ZuluString(), 'sent_to' => $reminder->sent_to, 'reason' => $reminder->reason,
                'days_overdue' => $reminder->days_overdue,
            ])->all());
    }

    /**
     * @param  array{key: string, title: string, enabled: bool, days: int, subject: string, text: string, installation_subject: string, installation_text: string}  $target
     * @param  list<array{key: string, title: string, enabled: bool, days: int, subject: string, text: string, installation_subject: string, installation_text: string}>  $earlier
     * @param  list<mixed>  $doneKeys
     * @return 'sent'|'skipped'|'none'
     */
    private function remind(Invoice $invoice, array $target, array $earlier, array $doneKeys, int $daysOverdue): string
    {
        $open = $this->payments->outstanding($invoice);
        $kind = DocumentKind::ofInvoice($invoice);
        // Without a bank account for this kind of sale the step stays open until there is one.
        if ($open === 0 || $this->invoiceSettings->profile($kind)['iban'] === '') {
            return 'none';
        }
        $to = trim((string) ($invoice->customer['email'] ?? ''));
        if (filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
            $this->skipEarlier($invoice, $earlier, $doneKeys, $daysOverdue);

            return $this->claim($invoice, $target['key'], InvoiceReminder::SKIPPED, null, 'Geen geldig e-mailadres van de klant.', $daysOverdue) !== null ? 'skipped' : 'none';
        }
        // Claim first: only queue the mail when this step is really ours (never twice, also not after a restart).
        $reminderId = $this->claim($invoice, $target['key'], InvoiceReminder::SENT, $to, null, $daysOverdue);
        if ($reminderId === null) {
            return 'none';
        }
        $english = $invoice->language === 'en';
        // What is still to pay: a part of the invoice may be credited.
        $values = [...$this->sender->values($invoice), 'bedrag' => InvoiceSender::amount($open, $english ? 'en' : 'nl'), 'dagen_te_laat' => (string) $daysOverdue];
        $default = PaymentReminderSettings::STEPS[$target['key']];
        $own = PaymentReminderSettings::mail($target, $kind);
        $subject = InvoiceSettings::fill($english ? $default['subject_en'] : $own['subject'], $values);
        $text = trim((string) preg_replace("/\n{3,}/", "\n\n", InvoiceSettings::fill($english ? $default['text_en'] : $own['text'], $values)));
        if ($values['betaallink'] !== '' && ! str_contains($text, $values['betaallink'])) {
            $text .= "\n\n".str_replace('{link}', $values['betaallink'], $english ? InvoiceSender::PAY_ONLINE_EN : InvoiceSender::PAY_ONLINE);
        }
        if (! $this->queue($invoice, $reminderId, $to, $subject, $text, $kind)) {
            return 'none';
        }
        $this->skipEarlier($invoice, $earlier, $doneKeys, $daysOverdue);

        return 'sent';
    }

    /**
     * Records the earlier steps that are already past as skipped.
     *
     * @param  list<array{key: string, title: string, enabled: bool, days: int, subject: string, text: string, installation_subject: string, installation_text: string}>  $earlier
     * @param  list<mixed>  $doneKeys
     */
    private function skipEarlier(Invoice $invoice, array $earlier, array $doneKeys, int $daysOverdue): void
    {
        foreach ($earlier as $step) {
            if (! in_array($step['key'], $doneKeys, true)) {
                $this->claim($invoice, $step['key'], InvoiceReminder::SKIPPED, null, 'Factuur was al verder dan deze stap.', $daysOverdue);
            }
        }
    }

    /** The row of a step; null when the step was already there (another round was first). */
    private function claim(Invoice $invoice, string $key, string $status, ?string $to, ?string $reason, int $daysOverdue): ?string
    {
        // ON CONFLICT DO NOTHING: a clash never aborts a surrounding transaction.
        $id = (string) Str::uuid();
        $inserted = InvoiceReminder::query()->insertOrIgnore([
            'id' => $id, 'tenant_id' => $this->tenancy->id(), 'invoice_id' => $invoice->id, 'step_key' => $key, 'status' => $status,
            'sent_at' => CarbonImmutable::now(), 'sent_to' => $to, 'reason' => $reason, 'days_overdue' => min(32767, $daysOverdue),
        ]);

        return $inserted === 1 ? $id : null;
    }
}
