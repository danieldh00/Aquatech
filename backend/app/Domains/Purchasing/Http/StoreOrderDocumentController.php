<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Articles\Media\PdfCheck;
use App\Domains\Audit\AuditLog;
use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Purchasing\PurchaseOrderDocument;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;

/**
 * POST /api/purchasing/orders/{order}/document: keeps the supplier PDF with the order (TAK-0021); a new one replaces the
 * old. The file is checked on its content, not on its name, and stored encrypted.
 */
final class StoreOrderDocumentController
{
    /** Largest PDF in kilobytes. */
    private const int MAX_KILOBYTES = 10240;

    public function __invoke(Request $request, PurchaseOrder $order, AuditLog $audit): JsonResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:'.self::MAX_KILOBYTES]]);
        $path = $request->file('file')?->getRealPath();
        $bytes = is_string($path) ? file_get_contents($path) : false;
        if (! is_string($bytes) || ! str_starts_with($bytes, '%PDF-')) {
            return new JsonResponse(['message' => __('purchasing.document_not_pdf'), 'code' => 'invalid_file'], 422);
        }
        $problem = PdfCheck::problem($bytes);
        if ($problem !== null) {
            return new JsonResponse(['message' => __('articles.'.$problem), 'code' => 'invalid_file'], 422);
        }
        /** @var User $actor */
        $actor = $request->user();
        $name = 'Document '.$order->number.'.pdf';
        $document = PurchaseOrderDocument::query()->updateOrCreate(['order_id' => $order->id], [
            'name' => $name,
            'size' => strlen($bytes),
            'content_hash' => hash('sha256', $bytes),
            'data' => Crypt::encryptString($bytes),
            'created_by' => $actor->id,
        ]);
        $audit->record('purchasing.document_stored', $actor->id, ['order' => $order->number, 'size' => $document->size]);

        return new JsonResponse(['document' => OrderData::documentView($document)], 201);
    }
}
