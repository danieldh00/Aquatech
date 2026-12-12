<?php

namespace App\Domains\Klanten;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Copies the customers and debtors of the old app (PostgreSQL schema of the old hub) into this database. A customer
 * in the old app is a row in `users` with a role of the kind klant (a guest or system row is not a customer). The ids
 * stay the same, so old links and later imports of quotes, orders and invoices find their customer again.
 *
 * Safe to run again: a customer or debtor that is already here (same id) is left alone, so work done in the new app
 * is never overwritten. Passwords of the old app are not copied (ADR 0013): a customer who could sign in gets a new
 * invitation; if an account with the same e-mail address exists here it is linked.
 */
final class LegacyCustomerImporter
{
    /** The role every old installation has for customers; roles of the kind klant that the owner added come on top. */
    private const string DEFAULT_CUSTOMER_ROLE = 'klant';

    /**
     * @param  string  $schema  schema of the old hub (a plain identifier)
     * @return array<string, int> counts of what happened, for the report
     */
    public function run(ConnectionInterface $legacy, string $schema, bool $dryRun = false): array
    {
        if (preg_match('/^[a-z_][a-z0-9_]*$/', $schema) !== 1) {
            throw new \InvalidArgumentException('The schema name is not a plain identifier.');
        }

        $counts = [
            'customers_created' => 0, 'customers_existing' => 0, 'customers_with_login' => 0, 'logins_linked' => 0,
            'emails_dropped' => 0, 'vat_dropped' => 0, 'kvk_dropped' => 0, 'wholesale_dropped' => 0,
            'debtors_created' => 0, 'debtors_existing' => 0, 'debtor_links_dropped' => 0,
        ];

        DB::beginTransaction();
        try {
            $tenant = $this->mainTenant($legacy, $schema);
            $this->importCustomers($legacy, $schema, $tenant, $counts);
            $this->importDebtors($legacy, $schema, $tenant, $counts);
            $dryRun ? DB::rollBack() : DB::commit();
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }

        return $counts;
    }

    /** The main organisation of the old app: the oldest live organisation that has no parent. */
    private function mainTenant(ConnectionInterface $legacy, string $schema): string
    {
        $id = $legacy->table($schema.'.tenants')->whereNull('parent_id')->where('environment', 'live')->orderBy('created_at')->value('id');
        if (! is_string($id)) {
            throw new \RuntimeException('No main organisation found in the old database.');
        }

        return $id;
    }

    /**
     * @param  array<string, int>  $counts
     */
    private function importCustomers(ConnectionInterface $legacy, string $schema, string $tenant, array &$counts): void
    {
        $roles = [self::DEFAULT_CUSTOMER_ROLE];
        foreach ($legacy->table($schema.'.roles')->where('tenant_id', $tenant)->where('kind', 'klant')->pluck('role_key') as $key) {
            $roles[] = $this->str($key);
        }

        $existing = Customer::query()->pluck('id')->flip()->all();
        $emails = Customer::query()->whereNotNull('email')->pluck('id', 'email')->mapWithKeys(static fn ($id, $email): array => [mb_strtolower((string) $email) => $id])->all();
        $linked = Customer::query()->whereNotNull('user_id')->pluck('user_id')->flip()->all();

        $rows = $legacy->table($schema.'.users')
            ->where('tenant_id', $tenant)->where('kind', 'account')->whereIn('role', $roles)
            ->select(['id', 'display_name', 'username', 'email', 'phone', 'address', 'company_name', 'kvk_number', 'vat_number', 'customer_group',
                'business_request', 'wholesale', 'wholesale_discount', 'payment_days', 'document_language', 'reminders_off', 'archived_at',
                'vat_status', 'vat_checked_at', 'password_hash', 'created_at'])
            ->orderBy('created_at')->orderBy('id');

        foreach ($rows->cursor() as $row) {
            $id = $this->str($row->id);
            if (isset($existing[$id])) {
                $counts['customers_existing']++;

                continue;
            }

            $email = $this->text($row->email, 200);
            $email = $email === null ? null : mb_strtolower($email);
            if ($email !== null && (isset($emails[$email]) || filter_var($email, FILTER_VALIDATE_EMAIL) === false)) {
                $email = null;
                $counts['emails_dropped']++;
            }
            if ($email !== null) {
                $emails[$email] = $id;
            }

            $vat = VatNumber::normalize($this->text($row->vat_number, 40));
            if ($vat !== '' && ! VatNumber::isValid($vat)) {
                $counts['vat_dropped']++;
                $vat = '';
            }
            $kvk = (string) preg_replace('/[\s.\-]/', '', $this->str($row->kvk_number));
            if ($kvk !== '' && preg_match('/^\d{8}$/', $kvk) !== 1) {
                $counts['kvk_dropped']++;
                $kvk = '';
            }

            $business = $row->customer_group === Customer::BUSINESS;
            $wholesale = $this->whole($row->wholesale) === 1;
            if ($wholesale && ! $business) {
                $wholesale = false;
                $counts['wholesale_dropped']++;
            }
            $status = in_array($row->vat_status, ['geldig', 'ongeldig', 'onbereikbaar'], true) && $vat !== '' ? $row->vat_status : null;

            $accountId = null;
            if ($row->password_hash !== null) {
                $counts['customers_with_login']++;
                $account = $email === null ? null : User::query()->select(['id'])->where('email', $email)->first();
                if ($account !== null && ! isset($linked[$account->id])) {
                    $accountId = $account->id;
                    $linked[$account->id] = true;
                    $counts['logins_linked']++;
                }
            }

            $customer = new Customer;
            $customer->forceFill([
                'id' => $id,
                'name' => mb_substr($this->text($row->display_name, 120) ?? $this->text($row->username, 120) ?? 'Onbekend', 0, 120),
                'company_name' => $this->text($row->company_name, 120),
                'email' => $email,
                'phone' => $this->text($row->phone, 40),
                'address' => $this->text($row->address, 400),
                'customer_group' => $business ? Customer::BUSINESS : Customer::PRIVATE,
                'kvk_number' => $kvk === '' ? null : $kvk,
                'vat_number' => $vat === '' ? null : $vat,
                'vat_status' => $status,
                'vat_checked_at' => $status === null ? null : $this->moment($row->vat_checked_at),
                'business_requested_at' => ! $business && trim($this->str($row->business_request)) !== '' ? $this->moment($row->created_at) : null,
                'wholesale' => $wholesale,
                'wholesale_discount_bp' => $wholesale ? max(0, min(Customer::MAX_WHOLESALE_DISCOUNT_BP, (int) round($this->decimal($row->wholesale_discount) * 100))) : 0,
                'payment_days' => $row->payment_days === null ? null : max(0, min(365, $this->whole($row->payment_days))),
                'document_language' => $row->document_language === 'en' ? 'en' : 'nl',
                'reminders_off' => $this->whole($row->reminders_off) === 1,
                'user_id' => $accountId,
                'archived_at' => $this->moment($row->archived_at),
                'created_at' => $this->moment($row->created_at),
            ])->save();
            $existing[$id] = true;
            $counts['customers_created']++;
        }
    }

    /**
     * @param  array<string, int>  $counts
     */
    private function importDebtors(ConnectionInterface $legacy, string $schema, string $tenant, array &$counts): void
    {
        $existing = Debtor::query()->pluck('id')->flip()->all();
        $numbers = Debtor::query()->pluck('number')->flip()->all();
        $customers = Customer::query()->pluck('id')->flip()->all();
        $withDebtor = Debtor::query()->whereNotNull('customer_id')->pluck('customer_id')->flip()->all();

        $rows = $legacy->table($schema.'.debtors')->where('tenant_id', $tenant)
            ->select(['id', 'number', 'name', 'contact', 'address', 'email', 'phone', 'vat_number', 'customer_id', 'shop_customer_id', 'source', 'created_at', 'updated_at'])
            ->orderBy('number');

        foreach ($rows->cursor() as $row) {
            $id = $this->str($row->id);
            $number = $this->whole($row->number);
            if (isset($existing[$id]) || isset($numbers[$number])) {
                $counts['debtors_existing']++;

                continue;
            }

            $customerId = $row->customer_id === null ? null : $this->str($row->customer_id);
            if ($customerId !== null && (! isset($customers[$customerId]) || isset($withDebtor[$customerId]))) {
                // The customer is not here (a guest) or already has a debtor: the debtor stays, without the link.
                $customerId = null;
                $counts['debtor_links_dropped']++;
            }
            if ($customerId !== null) {
                $withDebtor[$customerId] = true;
            }

            $email = $this->text($row->email, 200);
            $email = $email === null ? null : mb_strtolower($email);
            $name = $this->text($row->name, 200) ?? '';
            $debtor = new Debtor;
            $debtor->forceFill([
                'id' => $id,
                'number' => $number,
                'name' => $name,
                'contact' => $this->text($row->contact, 200),
                'address' => $this->text($row->address, 400),
                'email' => $email,
                'phone' => $this->text($row->phone, 40),
                'vat_number' => $this->text($row->vat_number, 30),
                'match_key' => Debtor::matchKey($email, $name),
                'customer_id' => $customerId,
                'shop_customer_id' => $this->text($row->shop_customer_id, 64),
                'source' => array_key_exists($this->str($row->source), Debtor::SOURCES) ? $row->source : 'factuur',
                'created_at' => $this->moment($row->created_at),
                'updated_at' => $this->moment($row->updated_at),
            ])->save();
            $existing[$id] = true;
            $numbers[$number] = true;
            $counts['debtors_created']++;
        }
    }

    /** Trimmed text cut to the column length; empty becomes null. */
    private function text(mixed $value, int $length): ?string
    {
        $text = trim(mb_substr(str_replace("\r", '', is_scalar($value) ? (string) $value : ''), 0, $length));

        return $text === '' ? null : $text;
    }

    private function moment(mixed $value): ?CarbonImmutable
    {
        return is_string($value) && $value !== '' ? CarbonImmutable::parse($value) : null;
    }

    /**
     * A database value as text; anything that is not a scalar is empty.
     */
    private function str(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * A database value as a whole number; anything that is not a number is 0.
     */
    private function whole(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    /**
     * A database value as a decimal number; anything that is not a number is 0.
     */
    private function decimal(mixed $value): float
    {
        return is_numeric($value) ? (float) $value : 0.0;
    }
}
