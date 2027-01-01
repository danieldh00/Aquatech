<?php

namespace App\Domains\Klanten;

use App\Domains\Settings\CompanyProfile;
use App\Domains\Team\Invitation;
use App\Domains\Team\RoleLookup;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Shop accounts as seen from the domain Klanten (ADR 0048): a shop account is a user with the role klant and a linked
 * customer (ADR 0022). The webshop registers and reads customers only through this service, as plain arrays.
 *
 * @phpstan-type ShopCustomer array{id: string, name: string, email: string|null, group: string, company_name: string|null, business_requested: bool, wholesale: bool, wholesale_discount_bp: int, vat_number: string|null}
 */
final class ShopCustomers
{
    /** The default role of the kind klant (migration 0020). */
    private const string CUSTOMER_ROLE = 'klant';

    public function __construct(private readonly RoleLookup $roles, private readonly Invitation $invitation, private readonly CompanyProfile $company) {}

    /**
     * Makes the account and its customer in one transaction. A business registration stays private until an
     * administrator approves it (business_requested_at). A customer that staff made or imported before (same address,
     * no account yet) never gets the registrant's account (TAK-0152): the registrant has not proven the mailbox, and a
     * confirmation click by the real owner must not hand the customer's data to whoever chose the password. Instead,
     * when the shop can mail, the customer gets an account of its own with the "wachtwoord instellen" mail, exactly as
     * Klanten > Uitnodigen does (ADR 0022), and the registration's input is discarded. Returns the account, or a code:
     * `email_taken` (the address already has an account, or the role is missing), `customer_invited` (the existing
     * customer got the set-password mail) or `customer_exists` (a customer with this address exists but cannot be
     * invited here: no mail, archived or anonymised).
     *
     * @param  array{name: string, email: string, password: string, phone: string|null, company_name: string|null, kvk_number: string|null, vat_number: string|null}  $input
     * @param  bool  $canMail  Whether the shop can mail now; the account itself always starts unconfirmed.
     */
    public function register(array $input, bool $canMail): User|string
    {
        $roleId = $this->roles->idByKey(self::CUSTOMER_ROLE);
        if ($roleId === null || User::query()->where('email', $input['email'])->exists()) {
            return 'email_taken';
        }

        try {
            $outcome = DB::transaction(function () use ($input, $roleId, $canMail): User|Customer|string {
                // At most one row: customers_tenant_email_unique is on (tenant_id, lower(email)) (migration 0110).
                $existing = Customer::query()
                    ->whereRaw('lower(email) = ?', [$input['email']])
                    ->lockForUpdate()
                    ->first();
                if ($existing !== null) {
                    if ($existing->user_id !== null) {
                        return 'email_taken';
                    }
                    if (! $canMail || $existing->archived_at !== null || $existing->anonymized_at !== null) {
                        return 'customer_exists';
                    }

                    return $this->inviteExisting($existing, $roleId);
                }

                $user = new User;
                $user->forceFill([
                    'name' => $input['name'],
                    'email' => $input['email'],
                    'phone' => $input['phone'],
                    'role_id' => $roleId,
                    'password' => $input['password'],
                    'must_change_password' => false,
                    // Only a link from a mail proves the address (Melding: TAK-0652), also when the shop cannot mail yet.
                    'email_verified_at' => null,
                ])->save();

                $business = $input['company_name'] !== null;
                $customer = new Customer;
                $customer->forceFill([
                    'name' => $input['name'],
                    'company_name' => $input['company_name'],
                    'email' => $input['email'],
                    'phone' => $input['phone'],
                    'kvk_number' => $business ? $input['kvk_number'] : null,
                    'vat_number' => $business ? $input['vat_number'] : null,
                    'business_requested_at' => $business ? now() : null,
                    'user_id' => $user->id,
                ])->save();

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            // Two registrations with the same address at once: the first one keeps it.
            return 'email_taken';
        }
        if ($outcome instanceof Customer) {
            /** @var User $account */
            $account = $outcome->account;
            $this->invitation->sendCustomer($account, $this->company->get()['name']);

            return 'customer_invited';
        }
        if (is_string($outcome)) {
            return $outcome;
        }
        // A business sign-up with a VAT number: Prijsafspraken checks it with VIES (ADR 0150).
        if ($input['company_name'] !== null && $input['vat_number'] !== null) {
            $customerId = Customer::query()->where('user_id', $outcome->id)->value('id');
            if (is_string($customerId)) {
                BusinessRequested::dispatch($customerId);
            }
        }

        return $outcome;
    }

    /**
     * Gives an existing customer an account of its own, as InviteCustomerController does: nobody knows the password
     * until the owner sets one with the link that goes to the customer's own address. Returns the customer with the
     * account loaded; the caller sends the mail after the transaction.
     */
    private function inviteExisting(Customer $customer, string $roleId): Customer
    {
        $user = new User;
        $user->forceFill([
            'name' => $customer->name,
            'email' => $customer->email,
            'phone' => $customer->phone,
            'role_id' => $roleId,
            'password' => Str::random(64),
            'must_change_password' => true,
        ])->save();
        $customer->forceFill(['user_id' => $user->id])->save();
        $customer->setRelation('account', $user);

        return $customer;
    }

    /**
     * The customer linked to an account, or null (staff, or an archived or anonymised customer).
     *
     * @return ShopCustomer|null
     */
    public function ofUser(string $userId): ?array
    {
        $customer = Customer::query()
            ->select(['id', 'name', 'email', 'customer_group', 'company_name', 'business_requested_at', 'wholesale', 'wholesale_discount_bp', 'vat_number'])
            ->where('user_id', $userId)
            ->whereNull('archived_at')
            ->whereNull('anonymized_at')
            ->first();
        if ($customer === null) {
            return null;
        }
        $business = $customer->customer_group === Customer::BUSINESS;
        $wholesale = $business && $customer->wholesale;

        return [
            'id' => $customer->id,
            'name' => $customer->name,
            'email' => $customer->email,
            'group' => $customer->customer_group,
            'company_name' => $customer->company_name,
            'business_requested' => $customer->business_requested_at !== null && ! $business,
            'wholesale' => $wholesale,
            // The fixed wholesale discount (ADR 0092): the shop shows it; prices always come from ShopPricer.
            'wholesale_discount_bp' => $wholesale ? $customer->wholesale_discount_bp : 0,
            // Only the approved VAT number of a business customer: a requested one shifts no VAT (ADR 0092).
            'vat_number' => $business ? $customer->vat_number : null,
        ];
    }

    /**
     * A signed-in private customer asks for a business account (ADR 0092), as the old shop's account page did: the
     * company details are kept and an administrator approves them later. False when the account has no customer or is
     * already business.
     *
     * @param  array{company_name: string, kvk_number: string, vat_number: string|null}  $input
     */
    public function requestBusiness(string $userId, array $input): bool
    {
        $customer = Customer::query()
            ->where('user_id', $userId)
            ->whereNull('archived_at')
            ->whereNull('anonymized_at')
            ->first();
        if ($customer === null || $customer->customer_group === Customer::BUSINESS) {
            return false;
        }
        $customer->forceFill([
            'company_name' => $input['company_name'],
            'kvk_number' => $input['kvk_number'],
            'vat_number' => $input['vat_number'],
            'vat_status' => null,
            'vat_checked_at' => null,
            'vat_name' => null,
            'business_requested_at' => now(),
        ])->save();
        if ($input['vat_number'] !== null) {
            BusinessRequested::dispatch($customer->id);
        }

        return true;
    }

    /**
     * Whether an address is on the card of a customer other than the one of this account (one card per address).
     *
     * @param  string  $email  The address, lower case.
     */
    public function emailOnOtherCard(string $userId, string $email): bool
    {
        return Customer::query()->whereRaw('lower(email) = ?', [$email])
            ->where(static fn (Builder $query) => $query->whereNull('user_id')->orWhere('user_id', '!=', $userId))
            ->exists();
    }

    /**
     * Puts what a customer changed in "Mijn profiel" on the customer card too (Melding: TAK-0533): quotes, invoices and
     * reminders go to the address on the card. Call it in the transaction that changes the account.
     *
     * @param  array{name?: string, phone?: string|null, email?: string}  $fields
     * @return string|null The customer whose card changed; null when the card already had this or there is none.
     */
    public function followAccount(string $userId, array $fields): ?string
    {
        $customer = Customer::query()->where('user_id', $userId)->whereNull('anonymized_at')->lockForUpdate()->first();
        if ($customer === null || ! $customer->forceFill($fields)->isDirty()) {
            return null;
        }
        $customer->save();

        return $customer->id;
    }

    /**
     * Keeps a VIES check made while ordering on the customer (ADR 0092), so the invoice of an order with VAT shifted
     * sees the same valid number. Only when the number is still the customer's.
     */
    public function recordVatCheck(string $customerId, string $vatNumber, VatCheckResult $result): void
    {
        Customer::query()
            ->whereKey($customerId)
            ->where('vat_number', $vatNumber)
            ->update([
                'vat_status' => $result->status,
                'vat_checked_at' => $result->checkedAt,
                'vat_name' => $result->name === '' ? null : $result->name,
                'updated_at' => now(),
            ]);
    }

    /** Whether the account has a role of the kind klant (else it is staff). */
    public function isCustomerAccount(User $user): bool
    {
        return $user->isCustomer();
    }
}
