<?php

namespace App\Domains\Invoices\Visma\Http;

use App\Domains\Invoices\Visma\VismaInvoice;

/**
 * Where an invoice stands in Visma, for the invoice screen.
 */
final class VismaInvoiceData
{
    /**
     * @return array{sent: bool, visma_number: string|null, synced_at: string|null, error: string|null}
     */
    public static function of(?VismaInvoice $record): array
    {
        return [
            'sent' => $record?->visma_invoice_id !== null,
            'visma_number' => $record?->visma_number,
            'synced_at' => $record?->synced_at?->toIso8601String(),
            'error' => $record?->error,
        ];
    }
}
