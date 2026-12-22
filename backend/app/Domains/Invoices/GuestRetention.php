<?php

namespace App\Domains\Invoices;

use App\Domains\Webshop\GuestOrderData;
use Illuminate\Support\Facades\DB;

/**
 * The daily retention of webshop guests without customer card (Melding: TAK-0334): draft invoices of the guest orders
 * past the retention period are anonymised first (they are found through those orders), then the orders themselves.
 * Final invoices stay (fiscal retention).
 */
final class GuestRetention
{
    public function __construct(private readonly GuestOrderData $orders) {}

    /**
     * @return array<string, int> counts per kind; empty when the period is 0 (never)
     */
    public function run(int $days): array
    {
        if ($days <= 0) {
            return [];
        }

        return DB::transaction(function () use ($days): array {
            $drafts = GuestInvoiceData::scrubDrafts(Invoice::query()->whereIn('web_order_id', $this->orders->retention($days)->select('id')));

            return [...$this->orders->applyRetention($days), 'invoices' => $drafts];
        });
    }
}
