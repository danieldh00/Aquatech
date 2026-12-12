<?php

namespace App\Domains\Stock\Freight\Http;

use App\Domains\Stock\Freight\FreightInvoices;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * One freight invoice with its spread over the receipts.
 */
final class ShowFreightInvoiceController
{
    public function __invoke(string $invoice, FreightInvoices $invoices): JsonResponse
    {
        return new JsonResponse($invoices->show($invoice) ?? throw new NotFoundHttpException('Vrachtfactuur niet gevonden.'));
    }
}
