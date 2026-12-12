<?php

namespace App\Domains\Klanten;

use App\Domains\Team\RoleLookup;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Shop accounts as seen from the domain Klanten (ADR 0048): a shop account is a user with the role klant and a linked
 * customer (ADR 0022). The webshop registers and reads customers only through this service, as plain arrays.
 *
 * @phpstan-type ShopCustomer array{id: string, name: string, email: string|null, group: string, company_name: string|null, business_requested: bool, wholesale: bool}
 */
final class ShopCustomers
{
    /** The default role of the kind klant (migration 0020). */
    private const string CUSTOMER_ROLE = 'klant';

    public function __construct(private readonly RoleLookup $roles) {}

    /**
     * Makes the account and its customer in one transaction. A business registration stays private until an
     * administrator approves it (business_requested_at). Null when the address already has an account or the role is
     * missing.
     *
     * @param  array{name: string, email: string, password: string, phone: string|null, company_name: string|null, kvk_number: string|null, vat_number: string|null}  $input
     */
    public function register(array $input, bool $verified): ?User
    {
        $roleId = $this->roles->idByKey(self::CUSTOMER_ROLE);
        if ($roleId === null || User::query()->where('email', $input['email'])->exists()) {
            return null;
        }

        return DB::transaction(function () use ($input, $roleId, $verified): User {
            $user = new User;
            $user->forceFill([
                'name' => $input['name'],
                'email' => $input['email'],
                'phone' => $input['phone'],
                'role_id' => $roleId,
                'password' => $input['password'],
                'must_change_password' => false,
                'email_verified_at' => $verified ? now() : null,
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
    }

    /**
     * The customer linked to an account, or null (staff, or an archived or anonymised customer).
     *
     * @return ShopCustomer|null
     */
    public function ofUser(string $userId): ?array
    {
        $customer = Customer::query()
            ->select(['id', 'name', 'email', 'customer_group', 'company_name', 'business_requested_at', 'wholesale'])
            ->where('user_id', $userId)
            ->whereNull('archived_at')
            ->whereNull('anonymized_at')
            ->first();
        if ($customer === null) {
            return null;
        }

        return [
            'id' => $customer->id,
            'name' => $customer->name,
            'email' => $customer->email,
            'group' => $customer->customer_group,
            'company_name' => $customer->company_name,
            'business_requested' => $customer->business_requested_at !== null && $customer->customer_group !== Customer::BUSINESS,
            'wholesale' => $customer->customer_group === Customer::BUSINESS && $customer->wholesale,
        ];
    }

    /** Whether the account has a role of the kind klant (else it is staff). */
    public function isCustomerAccount(User $user): bool
    {
        $user->loadMissing('role');

        return $user->role !== null && $user->role->kind === 'klant';
    }
}
