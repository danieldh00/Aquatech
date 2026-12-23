<?php

namespace App\Domains\Invoices\Http;

use App\Domains\Invoices\InvoiceText;
use App\Domains\Klanten\CustomerDirectory;
use Illuminate\Http\JsonResponse;

/**
 * What the invoice screen fills in after choosing a customer: address block, payment term, language and whether VAT
 * may be reverse charged (a VIES-checked VAT number of another EU country).
 */
final class CustomerProfileController
{
    public function __invoke(string $customer, CustomerDirectory $customers): JsonResponse
    {
        $profile = $customers->invoiceProfile($customer);
        if ($profile === null) {
            return new JsonResponse(['message' => InvoiceText::get('unknown_customer')], 404);
        }

        return new JsonResponse([
            'id' => $profile['id'],
            'customer' => [
                'name' => $profile['company_name'] ?? $profile['name'],
                'contact' => $profile['company_name'] !== null ? $profile['name'] : null,
                'address' => $profile['address'],
                'email' => $profile['email'],
                'phone' => $profile['phone'],
                'vat_number' => $profile['vat_number'],
            ],
            'payment_days' => $profile['payment_days'],
            'language' => $profile['language'],
            'reverse_charge_allowed' => CustomerDirectory::foreignVatApproved($profile['vat_number'], $profile['vat_status']),
        ]);
    }
}
