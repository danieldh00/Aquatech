<?php

namespace App\Domains\Klanten;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Checks a VAT number with VIES, the VAT database of the European Commission (REST API, fixed address, never input
 * of a user). A failure or an unexpected answer is "onbereikbaar", never an error: saving a customer never waits on VIES.
 */
final class VatChecker
{
    public const string URL = 'https://ec.europa.eu/taxation_customs/vies/rest-api/check-vat-number';

    private const int TIMEOUT_SECONDS = 8;

    /**
     * With the own VAT number as requester VIES gives a request identifier: the evidence of a check for VAT shifted to
     * the buyer (ADR 0092). Without it (or with an invalid one) the check is the same, without identifier.
     */
    public function check(string $normalized, string $requester = ''): VatCheckResult
    {
        $now = CarbonImmutable::now();
        // VIES calls Greece EL; the number after the prefix is sent separately.
        $body = ['countryCode' => substr($normalized, 0, 2), 'vatNumber' => substr($normalized, 2)];
        $requester = VatNumber::normalize($requester);
        if (VatNumber::isValid($requester)) {
            $body['requesterMemberStateCode'] = substr($requester, 0, 2);
            $body['requesterNumber'] = substr($requester, 2);
        }

        try {
            $response = Http::acceptJson()->timeout(self::TIMEOUT_SECONDS)->post(self::URL, $body);
        } catch (ConnectionException) {
            return new VatCheckResult(VatCheckResult::UNREACHABLE, $now);
        }

        $valid = $response->json('valid');
        if (! $response->successful() || ! is_bool($valid)) {
            return new VatCheckResult(VatCheckResult::UNREACHABLE, $now);
        }

        $name = $response->json('name');
        $name = is_string($name) ? trim((string) preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $name)) : '';
        // VIES gives "---" when it may not show the name.
        if (trim($name, '- ') === '') {
            $name = '';
        }

        // The address comes on several lines; one line with commas is what a form field can hold.
        $address = $response->json('address');
        $address = is_string($address) ? trim((string) preg_replace('/\s*[\r\n]+\s*/u', ', ', trim((string) preg_replace('/[\x00-\x09\x0b\x0c\x0e-\x1f\x7f]+/u', ' ', $address)))) : '';
        if (trim($address, '- ,') === '') {
            $address = '';
        }

        $requestId = $response->json('requestIdentifier');
        $requestId = is_string($requestId) ? mb_substr((string) preg_replace('/[^A-Za-z0-9\-]/', '', $requestId), 0, 60) : '';

        return new VatCheckResult($valid ? VatCheckResult::VALID : VatCheckResult::INVALID, $now, mb_substr($name, 0, 200), $requestId, mb_substr($address, 0, 300));
    }

    /**
     * Checks the customer's VAT number and keeps the result on the customer. Without a number the check is cleared.
     */
    public function recordOn(Customer $customer): void
    {
        $number = $customer->vat_number;
        if ($number === null || $number === '') {
            $customer->forceFill(['vat_status' => null, 'vat_checked_at' => null, 'vat_name' => null])->save();

            return;
        }

        $result = $this->check($number);
        $customer->forceFill([
            'vat_status' => $result->status,
            'vat_checked_at' => $result->checkedAt,
            'vat_name' => $result->name === '' ? null : $result->name,
        ])->save();
    }
}
