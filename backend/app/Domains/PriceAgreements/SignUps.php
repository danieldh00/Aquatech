<?php

namespace App\Domains\PriceAgreements;

use App\Domains\Audit\AuditLog;
use App\Domains\Klanten\Customer;
use App\Domains\Klanten\VatChecker;
use App\Domains\Webshop\Accounts\BusinessDecisionNotice;

/**
 * Klanten > Nieuwe aanmeldingen (ADR 0150, Melding: TAK-0043): business sign-ups from the webshop that wait for a
 * price group. A sign-up is a customer with an open business request (business_requested_at). Its VAT number is
 * checked with VIES in the background, but that never grants business prices by itself: VIES proves the number
 * exists, not that it belongs to this sign-up. Staff places it with one choice ("Indelen"), Basis proposed.
 *
 * @phpstan-type SignUpRow array{id: string, name: string, company_name: string|null, email: string|null, kvk_number: string|null, vat_number: string|null, vat_status: string|null, requested_at: string|null, customer_group: string, price_group_id: string|null}
 */
final class SignUps
{
    /** Most sign-ups in the list. */
    public const int LIMIT = 200;

    /** The group the screen proposes for a sign-up. */
    public const string BASIS = 'Basis';

    public function __construct(
        private readonly VatChecker $vat,
        private readonly BusinessDecisionNotice $notice,
        private readonly AuditLog $audit,
    ) {}

    /**
     * Open sign-ups, oldest first.
     *
     * @return list<SignUpRow>
     */
    public function open(): array
    {
        $rows = [];
        $customers = Customer::query()
            ->select(['id', 'name', 'company_name', 'email', 'kvk_number', 'vat_number', 'vat_status', 'business_requested_at', 'customer_group', 'price_group_id'])
            ->whereNotNull('business_requested_at')
            ->whereNull('archived_at')
            ->whereNull('anonymized_at')
            ->orderBy('business_requested_at')->orderBy('id')
            ->limit(self::LIMIT)
            ->get();
        foreach ($customers as $customer) {
            $rows[] = [
                'id' => $customer->id,
                'name' => $customer->name,
                'company_name' => $customer->company_name,
                'email' => $customer->email,
                'kvk_number' => $customer->kvk_number,
                'vat_number' => $customer->vat_number,
                'vat_status' => $customer->vat_status,
                'requested_at' => $customer->business_requested_at?->toIso8601ZuluString(),
                'customer_group' => $customer->customer_group,
                'price_group_id' => $customer->price_group_id,
            ];
        }

        return $rows;
    }

    /**
     * Checks the VAT number of an open sign-up with VIES and stores the result on the customer, so staff sees it in
     * the list. Changes neither customer group nor price group (security review: a public VAT number alone must not
     * unlock business prices).
     */
    public function placeByVat(string $customerId): void
    {
        $customer = Customer::query()->whereKey($customerId)->whereNull('archived_at')->whereNull('anonymized_at')->first();
        if ($customer === null || $customer->business_requested_at === null || $customer->customer_group !== Customer::PRIVATE
            || $customer->vat_number === null || $customer->vat_number === '') {
            return;
        }
        $this->vat->recordOn($customer);
        $this->audit->record('prijsafspraken.aanmelding_gecontroleerd', null, ['target' => $customer->id, 'vat_status' => $customer->vat_status]);
    }

    /**
     * Staff places a sign-up: business, in this group (null = no group, normal price), request closed. The customer
     * hears that the business account is approved. The request closes with one conditional update, so a second
     * concurrent call (double click) changes nothing and sends no second mail.
     *
     * @return bool false when the request was already closed
     */
    public function assign(Customer $customer, ?string $priceGroupId, string $actorId): bool
    {
        $closed = Customer::query()->whereKey($customer->id)->whereNotNull('business_requested_at')
            ->whereNull('archived_at')->whereNull('anonymized_at')
            ->update(['customer_group' => Customer::BUSINESS, 'price_group_id' => $priceGroupId, 'wholesale' => PriceGroup::isWholesaleGroup($priceGroupId), 'business_requested_at' => null, 'updated_at' => now()]);
        if ($closed !== 1) {
            return false;
        }
        $this->notice->send($customer->email, $customer->name, true);
        $this->audit->record('prijsafspraken.aanmelding_ingedeeld', $actorId, ['target' => $customer->id, 'group' => $priceGroupId]);

        return true;
    }
}
