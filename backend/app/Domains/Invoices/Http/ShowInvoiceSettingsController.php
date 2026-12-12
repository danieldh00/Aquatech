<?php

namespace App\Domains\Invoices\Http;

use App\Domains\Invoices\InvoiceMath;
use App\Domains\Invoices\InvoiceSettings;
use Illuminate\Http\JsonResponse;

/**
 * The invoice settings and company details, with the revenue groups and VAT rates for the category table.
 */
final class ShowInvoiceSettingsController
{
    public function __invoke(InvoiceSettings $settings): JsonResponse
    {
        return new JsonResponse([
            'settings' => $settings->get(),
            'profile' => $settings->profile(),
            'groups' => InvoiceMath::GROUPS,
            'vat_rates' => InvoiceMath::VAT_RATES,
        ]);
    }
}
