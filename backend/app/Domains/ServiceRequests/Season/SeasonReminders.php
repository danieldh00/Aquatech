<?php

namespace App\Domains\ServiceRequests\Season;

use App\Domains\Invoices\InvoiceSettings;
use App\Domains\Invoices\Payments\InvoicePayments;
use App\Domains\Klanten\Customer;
use App\Domains\Mail\MailAccount;
use App\Domains\Settings\Modules;
use App\Domains\WorkOrders\WorkOrder;
use App\Models\User;
use App\Support\Tenancy\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Seizoensherinneringen (ADR 0092): in spring (start the irrigation) and autumn (make it ready for winter) customers
 * with an installation get a mail, and Mijn portaal shows the reminder with a button to ask for maintenance (a
 * melding). Every hour the round looks whether a reminder is due; `season_reminders_sent` makes sure a customer gets it
 * once a year. A customer turns the mails off in Mijn portaal (preference `seasonReminders` of the account).
 *
 * Who gets it: a customer card with an account that is not disabled, an e-mail address and at least one work order
 * that is not cancelled, like in the old app.
 */
final class SeasonReminders
{
    /** At most this many mails per round; the rest follows the hour after. */
    private const int MAILS_PER_RUN = 100;

    public function __construct(
        private readonly SeasonReminderSettings $settings,
        private readonly InvoiceSettings $invoiceSettings,
        private readonly InvoicePayments $payments,
        private readonly MailAccount $mail,
        private readonly Modules $modules,
        private readonly Tenancy $tenancy,
    ) {}

    /**
     * Mails what is due. Nothing without the module or mail settings.
     *
     * @return array{sent: int, skipped: int}
     */
    public function run(?CarbonImmutable $today = null): array
    {
        $result = ['sent' => 0, 'skipped' => 0];
        if (! $this->modules->isOn(SeasonReminderSettings::MODULE) || $this->mail->source() === 'none') {
            return $result;
        }
        $today ??= CarbonImmutable::now('Europe/Amsterdam');
        $origin = $this->payments->origin();
        $profile = $this->invoiceSettings->profile();
        $replyTo = $profile['email'];
        $company = $profile['company_name'];
        $budget = self::MAILS_PER_RUN;
        foreach (SeasonReminderSettings::active($this->settings->items(), $today, SeasonReminderSettings::MAIL_WINDOW_DAYS) as $due) {
            if ($budget <= 0) {
                break;
            }
            $item = $due['item'];
            foreach ($this->recipients($item['key'], $due['year'], $budget) as $customer) {
                $budget--;
                $user = $customer->user_id === null ? null : User::query()->select(['id', 'name', 'email', 'preferences'])->find($customer->user_id);
                $address = Str::lower(trim((string) ($customer->email ?: $user?->email)));
                $optedOut = ($user?->preferences['seasonReminders'] ?? true) === false;
                if ($optedOut || filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
                    $this->claim($customer->id, $item['key'], $due['year'], true);
                    $result['skipped']++;

                    continue;
                }
                $claim = $this->claim($customer->id, $item['key'], $due['year'], false);
                if ($claim === null) {
                    continue;
                }
                $button = $origin === null ? null : $origin.'/app/portaal/meldingen/nieuw?herinnering='.rawurlencode($item['key']);
                $text = implode("\n\n", array_filter([
                    $customer->name !== '' ? 'Beste '.$customer->name.',' : 'Beste klant,',
                    $item['text'],
                    $button !== null ? 'Via de knop hieronder vraagt u in Mijn portaal direct een afspraak aan.' : 'Neem contact met ons op voor een afspraak.',
                    'Wilt u deze herinneringen niet meer ontvangen? Zet ze uit in Mijn portaal.',
                    $company !== '' ? "Met vriendelijke groet,\n".$company : '',
                ]));
                try {
                    Mail::to($address)->queue(new SeasonReminderMail($claim, $item['title'], $text, $button, filter_var($replyTo, FILTER_VALIDATE_EMAIL) !== false ? $replyTo : null));
                } catch (Throwable $exception) {
                    // The queue is down: give the claim back, so the next round tries this customer again.
                    DB::table('season_reminders_sent')->where('id', $claim)->delete();
                    Log::warning('Seizoensherinnering not queued: '.$exception->getMessage());

                    break 2;
                }
                $result['sent']++;
            }
        }

        return $result;
    }

    /**
     * The reminders Mijn portaal shows now (60 days after their date), and whether this account gets the mails.
     *
     * @return array{reminders: list<array{key: string, title: string, text: string, date: string}>, subscribed: bool}
     */
    public function forPortal(User $user, ?CarbonImmutable $today = null): array
    {
        $reminders = [];
        if ($this->modules->isOn(SeasonReminderSettings::MODULE)) {
            foreach (SeasonReminderSettings::active($this->settings->items(), $today ?? CarbonImmutable::now('Europe/Amsterdam'), SeasonReminderSettings::PORTAL_DAYS) as $due) {
                $reminders[] = ['key' => $due['item']['key'], 'title' => $due['item']['title'], 'text' => $due['item']['text'], 'date' => $due['date']];
            }
        }

        return ['reminders' => $reminders, 'subscribed' => ($user->preferences['seasonReminders'] ?? true) !== false];
    }

    /** Turns the mails on or off for this account. */
    public function subscribe(User $user, bool $on): void
    {
        $preferences = is_array($user->preferences) ? $user->preferences : [];
        $preferences['seasonReminders'] = $on;
        $user->forceFill(['preferences' => $preferences])->save();
    }

    /**
     * Customers who should get this reminder and did not yet have it this year.
     *
     * @return Collection<int, Customer>
     */
    private function recipients(string $key, int $year, int $limit): Collection
    {
        return Customer::query()->select(['customers.id', 'customers.name', 'customers.email', 'customers.user_id'])
            ->whereNull('customers.anonymized_at')->whereNotNull('customers.user_id')
            ->whereExists(fn (QueryBuilder $query) => $query->selectRaw('1')->from('users')->whereColumn('users.id', 'customers.user_id')->whereNull('users.disabled_at'))
            ->whereExists(fn (QueryBuilder $query) => $query->selectRaw('1')->from('work_orders')->whereColumn('work_orders.tenant_id', 'customers.tenant_id')
                ->whereColumn('work_orders.customer_id', 'customers.id')->whereNull('work_orders.deleted_at')->where('work_orders.status', '<>', WorkOrder::CANCELLED))
            ->whereNotExists(fn (QueryBuilder $query) => $query->selectRaw('1')->from('season_reminders_sent')->whereColumn('season_reminders_sent.tenant_id', 'customers.tenant_id')
                ->whereColumn('season_reminders_sent.customer_id', 'customers.id')->where('season_reminders_sent.reminder_key', $key)->where('season_reminders_sent.year', $year))
            ->orderBy('customers.id')->limit($limit)->get();
    }

    /** Records the reminder for this customer and year; null when another round was first. */
    private function claim(string $customerId, string $key, int $year, bool $skipped): ?string
    {
        $id = (string) Str::uuid();
        $inserted = DB::table('season_reminders_sent')->insertOrIgnore([
            'id' => $id, 'tenant_id' => $this->tenancy->id(), 'customer_id' => $customerId, 'reminder_key' => $key, 'year' => $year,
            'skipped' => $skipped, 'sent_at' => CarbonImmutable::now(),
        ]);

        return $inserted === 1 ? $id : null;
    }
}
