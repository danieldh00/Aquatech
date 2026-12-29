<?php

namespace App\Domains\Klanten\PersonData;

use App\Domains\Audit\AuditEntry;
use App\Domains\Auth\Microsoft\AccountLink;
use App\Domains\Auth\PasswordTokens;
use App\Domains\Klanten\Customer;
use App\Domains\Klanten\Debtor;
use App\Domains\Team\UserAccess;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * What the Klanten domain itself holds of a person: the customer record, the sign-in account, the debtor records and
 * the security log. The audit log is append-only, so its lines (which carry an IP address of the customer's own
 * sign-ins) are exported but not erased; they hold no name, address or other contact data.
 */
final class CustomerRecordSource implements PersonDataSource
{
    /** What takes the place of the name of an erased person. */
    public const string ANONYMOUS_NAME = 'Verwijderde persoon';

    private const int EXPORT_LIMIT = 2000;

    public function __construct(private readonly UserAccess $access) {}

    public function tables(): array
    {
        return ['customers', 'users', 'debtors', 'password_reset_tokens', 'invitation_tokens'];
    }

    public function sheets(Customer $customer): array
    {
        $customer->loadMissing('account');
        $account = $customer->account;

        $record = [
            ['Naam', $customer->name], ['Bedrijfsnaam', $customer->company_name], ['E-mailadres', $customer->email],
            ['Telefoon', $customer->phone], ['Adres', $customer->address], ['Klantgroep', $customer->customer_group],
            ['KvK-nummer', $customer->kvk_number], ['Btw-nummer', $customer->vat_number], ['Groothandel', $customer->wholesale],
            ['Betaaltermijn (dagen)', $customer->payment_days], ['Documenttaal', $customer->document_language],
            ['Geen betalingsherinneringen', $customer->reminders_off], ['Automatisch factureren', $customer->auto_invoice], ['Aangemaakt', $customer->created_at?->toIso8601String()],
            ['Gearchiveerd', $customer->archived_at?->toIso8601String()],
        ];
        $sheets = [new PersonSheet('Klant', ['Gegeven', 'Waarde'], $record)];

        if ($account !== null) {
            $sheets[] = new PersonSheet('Inlogaccount', ['Gegeven', 'Waarde'], [
                ['Naam', $account->name], ['E-mailadres (inlognaam)', $account->email], ['Telefoon', $account->phone],
                ['Uitgeschakeld', $account->disabled_at?->toIso8601String()], ['Tweestapsverificatie', $account->two_factor_confirmed_at !== null],
                ['Aangemaakt', $account->created_at?->toIso8601String()],
            ]);
        }

        $debtors = [];
        foreach (Debtor::query()->select(Debtor::COLUMNS)->where('customer_id', $customer->id)->orderBy('number')->limit(self::EXPORT_LIMIT)->get() as $debtor) {
            $debtors[] = [$debtor->number, $debtor->name, $debtor->contact, $debtor->address, $debtor->email, $debtor->phone, $debtor->vat_number,
                $debtor->source, $debtor->created_at?->toIso8601String()];
        }
        $sheets[] = new PersonSheet('Debiteuren', ['Nummer', 'Naam', 'Contactpersoon', 'Adres', 'E-mailadres', 'Telefoon', 'Btw-nummer', 'Herkomst', 'Aangemaakt'], $debtors);

        $log = [];
        $entries = AuditEntry::query()
            ->select(['event', 'ip_address', 'user_agent', 'occurred_at'])
            ->where(function ($query) use ($customer, $account): void {
                $query->where('context->target', $customer->id);
                if ($account !== null) {
                    $query->orWhere('user_id', $account->id);
                }
            })
            ->orderByDesc('occurred_at')->limit(self::EXPORT_LIMIT)->get();
        foreach ($entries as $entry) {
            $log[] = [$entry->occurred_at->toIso8601String(), $entry->event, $entry->ip_address, $entry->user_agent];
        }
        $sheets[] = new PersonSheet('Beveiligingslogboek', ['Moment', 'Gebeurtenis', 'IP-adres', 'Apparaat'], $log);

        return $sheets;
    }

    public function blockers(Customer $customer): array
    {
        return [];
    }

    public function retainedDebtorIds(Customer $customer): array
    {
        return [];
    }

    public function anonymize(Customer $customer): array
    {
        $counts = ['customers' => 1, 'accounts' => 0, 'debtors' => 0, 'sessions' => 0];
        $customer->loadMissing('account');
        $account = $customer->account;

        $customer->forceFill([
            'name' => self::ANONYMOUS_NAME,
            'company_name' => null, 'email' => null, 'phone' => null, 'address' => null, 'kvk_number' => null,
            'vat_number' => null, 'vat_status' => null, 'vat_checked_at' => null, 'vat_name' => null,
            'business_requested_at' => null, 'wholesale' => false, 'wholesale_discount_bp' => 0, 'payment_days' => null,
            // Whether reminders go out stays as it was: a kept invoice that is still open must be paid (Melding: TAK-0531).
            'archived_at' => $customer->archived_at ?? now(), 'anonymized_at' => now(),
        ])->save();

        if ($account !== null) {
            $oldEmail = $account->email;
            $account->forceFill([
                'name' => self::ANONYMOUS_NAME,
                // The address is the sign-in name and unique: an unreadable stand-in keeps the row valid.
                'username' => null,
                'email' => 'verwijderd-'.Str::lower(Str::random(12)).'@verwijderd.invalid',
                'phone' => null,
                'email_verified_at' => null,
                'password' => Hash::make(Str::random(64)),
                'must_change_password' => false,
                'disabled_at' => $account->disabled_at ?? now(),
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null,
            ] + AccountLink::NONE)->save();
            $counts['accounts'] = 1;
            $counts['sessions'] = $this->access->revoke($account);
            PasswordTokens::forget($oldEmail);
        }

        return $counts;
    }

    /**
     * Anonymises the debtors of the customer except the ones that must be kept; called by the service after it has
     * asked every source which debtors are protected.
     *
     * @param  list<string>  $retained
     * @return array<string, int>
     */
    public function anonymizeDebtors(Customer $customer, array $retained): array
    {
        $counts = ['debtors' => 0, 'kept_debtors' => 0];
        foreach (Debtor::query()->select(Debtor::COLUMNS)->where('customer_id', $customer->id)->get() as $debtor) {
            if (in_array($debtor->id, $retained, true)) {
                $counts['kept_debtors']++;

                continue;
            }
            $debtor->forceFill([
                'name' => self::ANONYMOUS_NAME, 'contact' => null, 'address' => null, 'email' => null, 'phone' => null,
                'vat_number' => null, 'match_key' => null, 'customer_id' => null, 'shop_customer_id' => null,
            ])->save();
            $counts['debtors']++;
        }

        return $counts;
    }
}
