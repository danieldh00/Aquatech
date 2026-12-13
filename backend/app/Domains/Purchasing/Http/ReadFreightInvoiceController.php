<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Purchasing\Documents\OrderDocumentFailed;
use App\Domains\Purchasing\Documents\SupplierDocumentReading;
use App\Domains\Purchasing\PurchaseOrder;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/purchasing/orders/{order}/freight-invoice/read: reads the invoice of a carrier (PDF) with the AI of the
 * organisation and proposes amount (excl. VAT), carrier, number and date for the freight form (the old "Vrachtfactuur
 * inlezen"). Nothing is booked: the user checks the fields and books the invoice themselves.
 */
final class ReadFreightInvoiceController
{
    public function __invoke(Request $request, PurchaseOrder $order, SupplierDocumentReading $reading, AuditLog $audit): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $bytes = ReadOrderDocumentController::upload($request);
        try {
            $read = $reading->read($bytes);
        } catch (OrderDocumentFailed $error) {
            return ReadOrderDocumentController::failed($error, $audit, $user, 'purchasing.freight_invoice_read_failed');
        }
        $answer = $read['answer'];
        // The carrier charge is the freight amount; without it the lines of the invoice added up.
        $amount = is_numeric($answer['freight_amount'] ?? null) ? (float) $answer['freight_amount'] : 0.0;
        if ($amount <= 0 && is_array($answer['lines'] ?? null)) {
            foreach ($answer['lines'] as $line) {
                if (is_array($line) && is_numeric($line['quantity'] ?? null) && is_numeric($line['unit_price'] ?? null)) {
                    $amount += (float) $line['quantity'] * (float) $line['unit_price'];
                }
            }
        }
        $date = is_string($answer['document_date'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $answer['document_date']) === 1 ? $answer['document_date'] : '';
        $audit->record('purchasing.freight_invoice_read', $user->id, ['order' => $order->number]);

        return new JsonResponse([
            'amount_cents' => $amount > 0 ? (int) round($amount * 100) : null,
            'carrier' => mb_substr(is_string($answer['supplier_name'] ?? null) ? $answer['supplier_name'] : '', 0, 80),
            'invoice_number' => mb_substr(is_string($answer['document_number'] ?? null) ? $answer['document_number'] : '', 0, 60),
            'invoice_date' => $date,
            'model' => $read['model'],
        ], 200, ['Cache-Control' => 'no-store']);
    }
}
