<?php

namespace App\Domains\Webshop\Orders;

use App\Domains\Klanten\CustomerDirectory;
use App\Domains\Klanten\ShopCustomers;
use App\Domains\Klanten\VatChecker;
use App\Domains\Klanten\VatCheckResult;
use App\Domains\Klanten\VatNumber;
use App\Domains\Settings\CompanyProfile;
use App\Domains\Webshop\Buyer;

/**
 * Whether the VAT of a webshop order is shifted to the buyer (ADR 0092, the rules of the old shop, W-01): a business
 * customer with an approved VAT number on the customer record, delivery (not pickup) in the EU country of that number
 * and never the Netherlands, and VIES does not call the number invalid at the moment of ordering. The shop only asks;
 * the decision is made here.
 *
 * @phpstan-type VatEvidence array{status: string, checked_at: string, request_id: string|null, name: string|null}
 */
final class VatShift
{
    /** Greece uses EL as VAT prefix and GR as country code. */
    private const array PREFIX_OF_COUNTRY = ['GR' => 'EL'];

    public function __construct(
        private readonly CustomerDirectory $customers,
        private readonly ShopCustomers $shopCustomers,
        private readonly VatChecker $checker,
        private readonly CompanyProfile $company,
    ) {}

    /**
     * The approved VAT number and the VIES evidence when the VAT may be shifted; else refused with a code the shop can
     * show. A check that VIES answered (valid or invalid) is also kept on the customer.
     *
     * @return array{number: string, check: VatEvidence}
     *
     * @throws OrderRefused
     */
    public function decide(string $customerId, Buyer $buyer, string $country, string $shippingMethod): array
    {
        $profile = $this->customers->invoiceProfile($customerId);
        $stored = $profile['vat_number'] ?? null;
        $number = VatNumber::normalize($stored);
        if (! $buyer->isBusiness() || $stored === null || ! self::fits($number, $country, $shippingMethod)) {
            throw new OrderRefused(422, 'vat_shift_not_allowed');
        }

        $result = $this->checker->check($number, $this->company->get()['vat_number']);
        if ($result->status !== VatCheckResult::UNREACHABLE) {
            $this->shopCustomers->recordVatCheck($customerId, $stored, $result);
        }
        if ($result->status === VatCheckResult::INVALID) {
            throw new OrderRefused(409, 'vat_invalid');
        }
        // VIES down: only shift when the number was checked as valid before (the invoice needs a valid number).
        if ($result->status === VatCheckResult::UNREACHABLE && ($profile['vat_status'] ?? null) !== VatCheckResult::VALID) {
            throw new OrderRefused(409, 'vat_unverified');
        }

        return [
            'number' => $number,
            'check' => [
                'status' => $result->status,
                'checked_at' => $result->checkedAt->toIso8601String(),
                'request_id' => $result->requestId === '' ? null : $result->requestId,
                'name' => $result->name === '' ? null : $result->name,
            ],
        ];
    }

    /**
     * The VAT number a customer keeps on the account, with the check stored there, as evidence on an order that
     * is not shifted (the VAT stays 21%; the beheerder can see the number was or was not valid, as in the old shop).
     * Nothing is asked of VIES here. Null without a customer or a number.
     *
     * @return array{number: string, check: VatEvidence}|null
     */
    public function recordOnly(?string $customerId): ?array
    {
        $profile = $customerId === null ? null : $this->customers->invoiceProfile($customerId);
        $number = VatNumber::normalize($profile['vat_number'] ?? null);
        if ($profile === null || $number === '') {
            return null;
        }
        $status = $profile['vat_status'] ?? null;

        return ['number' => $number, 'check' => [
            'status' => in_array($status, [VatCheckResult::VALID, VatCheckResult::INVALID], true) ? $status : VatCheckResult::UNREACHABLE,
            'checked_at' => now()->toIso8601String(),
            'request_id' => null,
            'name' => null,
        ]];
    }

    /**
     * Evidence for a VAT number typed at checkout by a logged-in private customer (TAK-0024, TAK-0095): the number is
     * checked with VIES here, so the proof is made by the API and not taken from the shop. Never changes the VAT, and
     * an invalid number or a VIES failure never stops the order (an unreachable VIES is marked "nog controleren").
     * Null when nothing usable was typed.
     *
     * @return array{number: string, check: VatEvidence}|null
     */
    public function typed(?string $raw): ?array
    {
        $number = VatNumber::normalize($raw);
        if ($number === '') {
            return null;
        }
        if (! VatNumber::isValid($number)) {
            return ['number' => $number, 'check' => ['status' => VatCheckResult::INVALID, 'checked_at' => now()->toIso8601String(), 'request_id' => null, 'name' => null]];
        }
        $result = $this->checker->check($number, $this->company->get()['vat_number']);

        return ['number' => $number, 'check' => [
            'status' => $result->status,
            'checked_at' => $result->checkedAt->toIso8601String(),
            'request_id' => $result->requestId === '' ? null : $result->requestId,
            'name' => $result->name === '' ? null : $result->name,
        ]];
    }

    /**
     * Whether a well-formed VAT number belongs to the delivery country, outside the Netherlands, and the order is
     * delivered (pickup is a supply in the Netherlands).
     */
    public static function fits(string $number, string $country, string $shippingMethod): bool
    {
        if ($shippingMethod === 'ophalen' || $country === 'NL' || $country === 'EL' || ! VatNumber::isValid($number)) {
            return false;
        }

        return substr($number, 0, 2) === (self::PREFIX_OF_COUNTRY[$country] ?? $country);
    }
}
