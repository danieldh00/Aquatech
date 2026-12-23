<?php

namespace App\Domains\Klanten;

use Illuminate\Support\Str;

/**
 * Read-only view on customers for other domains (webshop). Plain arrays, so no other domain holds a customer model
 * (ADR 0022, modulegrenzen).
 *
 * @phpstan-type PricingProfile array{id: string, name: string, group: string, wholesale: bool, wholesale_discount_bp: int, price_group_id: string|null}
 */
final class CustomerDirectory
{
    /**
     * What the price of a customer depends on: the group and, for a business customer, the wholesale mark, the fixed
     * wholesale discount (shown only; prices come from Prijsafspraken) and the price group. Null for an unknown, archived or anonymised customer.
     *
     * @return PricingProfile|null
     */
    public function pricingProfile(string $customerId): ?array
    {
        $customer = Customer::query()
            ->select(['id', 'name', 'customer_group', 'wholesale', 'wholesale_discount_bp', 'price_group_id'])
            ->whereKey($customerId)
            ->whereNull('archived_at')
            ->whereNull('anonymized_at')
            ->first();
        if ($customer === null) {
            return null;
        }
        $business = $customer->customer_group === Customer::BUSINESS;

        return [
            'id' => $customer->id,
            'name' => $customer->name,
            'group' => $customer->customer_group,
            'wholesale' => $business && $customer->wholesale,
            'wholesale_discount_bp' => $business && $customer->wholesale ? $customer->wholesale_discount_bp : 0,
            // Prijsafspraken (ADR 0150): only a business customer has a price group.
            'price_group_id' => $business ? $customer->price_group_id : null,
        ];
    }

    /** The customer card of a signed-in account (customers.user_id); null when the account has none. */
    public function idForUser(string $userId): ?string
    {
        $id = Customer::query()->where('user_id', $userId)->whereNull('anonymized_at')->value('id');

        return is_string($id) ? $id : null;
    }

    /**
     * Customers that do not want payment reminders (klantkaart), out of these ids.
     *
     * @param  list<string>  $ids
     * @return array<string, true>
     */
    public function withoutReminders(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids, static fn (string $id): bool => Str::isUuid($id))));
        if ($ids === []) {
            return [];
        }

        $off = [];
        foreach (Customer::query()->whereIn('id', $ids)->where('reminders_off', true)->pluck('id') as $id) {
            if (is_string($id)) {
                $off[$id] = true;
            }
        }

        return $off;
    }

    /** Whether this organisation has any customer yet (the take-over of old orders waits for them). */
    public function any(): bool
    {
        return Customer::query()->exists();
    }

    /**
     * Which of these customer ids exist (archived and anonymised ones too: an old order keeps its customer).
     *
     * @param  list<string>  $ids
     * @return array<string, true> the ids that exist, as keys
     */
    public function known(array $ids): array
    {
        $ids = array_values(array_filter($ids, static fn (string $id): bool => Str::isUuid($id)));
        if ($ids === []) {
            return [];
        }
        $known = [];
        foreach (Customer::query()->select(['id'])->whereIn('id', array_values(array_unique($ids)))->get() as $customer) {
            $known[$customer->id] = true;
        }

        return $known;
    }

    /**
     * What an invoice needs of a customer (domain Invoices, ADR 0050): the details for the address block, the payment
     * term and document language, and the VAT number with the outcome of the last VIES check. Null for an unknown or
     * anonymised customer.
     *
     * @return array{id: string, name: string, company_name: string|null, email: string|null, phone: string|null, address: string|null, vat_number: string|null, vat_status: string|null, payment_days: int|null, language: string, auto_invoice: bool}|null
     */
    public function invoiceProfile(string $customerId): ?array
    {
        $customer = Customer::query()
            ->select(['id', 'name', 'company_name', 'email', 'phone', 'address', 'vat_number', 'vat_status', 'payment_days', 'document_language', 'auto_invoice'])
            ->whereKey($customerId)
            ->whereNull('anonymized_at')
            ->first();
        if ($customer === null) {
            return null;
        }

        return [
            'id' => $customer->id,
            'name' => $customer->name,
            'company_name' => $customer->company_name,
            'email' => $customer->email,
            'phone' => $customer->phone,
            'address' => $customer->address,
            'vat_number' => $customer->vat_number,
            'vat_status' => $customer->vat_status,
            'payment_days' => $customer->payment_days,
            'language' => $customer->document_language,
            'auto_invoice' => $customer->auto_invoice,
        ];
    }

    /** Whether VAT may be reverse-charged to this customer: an approved VAT number of another EU country (Melding: TAK-0434). */
    public function reverseChargeAllowed(?string $customerId): bool
    {
        $profile = $customerId === null ? null : $this->invoiceProfile($customerId);

        return $profile !== null && self::foreignVatApproved($profile['vat_number'], $profile['vat_status']);
    }

    /** The rule itself: the check of the VAT number said valid, and it is not a Dutch number. */
    public static function foreignVatApproved(?string $vatNumber, ?string $vatStatus): bool
    {
        $vat = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $vatNumber));

        return $vatStatus === VatCheckResult::VALID && strlen($vat) > 4 && ! str_starts_with($vat, 'NL');
    }

    /** The kind a new quote of this customer starts with (`handel` or `installatie`, Melding: TAK-0360). */
    public function quoteKind(string $customerId): string
    {
        return Customer::query()->whereKey($customerId)->value('quote_kind') === 'installatie' ? 'installatie' : 'handel';
    }
}
