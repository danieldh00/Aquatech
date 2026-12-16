<?php

namespace App\Domains\Purchasing\Shipments;

use App\Domains\Articles\Media\PdfCheck;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;

/**
 * PDFs kept with a shipment (Melding: TAK-0088): upload, open, choose which go with the transport order mail, delete.
 * Files are checked on their content and stored encrypted. Every change answers with the whole shipment.
 */
final class ShipmentDocumentController
{
    /** Largest PDF in kilobytes. */
    private const int MAX_KILOBYTES = 10240;

    /** Most documents on one shipment. */
    private const int MAX_DOCUMENTS = 20;

    public function store(Request $request, Shipment $shipment, ShipmentData $data, AuditLog $audit): JsonResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:'.self::MAX_KILOBYTES], 'name' => ['sometimes', 'nullable', 'string', 'max:120']]);
        $path = $request->file('file')?->getRealPath();
        $bytes = is_string($path) ? file_get_contents($path) : false;
        if (! is_string($bytes) || ! str_starts_with($bytes, '%PDF-')) {
            return new JsonResponse(['message' => __('purchasing.document_not_pdf'), 'code' => 'invalid_file'], 422);
        }
        $problem = PdfCheck::problem($bytes);
        if ($problem !== null) {
            return new JsonResponse(['message' => __('articles.'.$problem), 'code' => 'invalid_file'], 422);
        }
        if (ShipmentDocument::query()->where('shipment_id', $shipment->id)->count() >= self::MAX_DOCUMENTS) {
            return new JsonResponse(['message' => 'Er hangen al '.self::MAX_DOCUMENTS.' documenten aan deze zending.', 'code' => 'too_many'], 422);
        }
        $hash = hash('sha256', $bytes);
        if (ShipmentDocument::query()->where('shipment_id', $shipment->id)->where('content_hash', $hash)->exists()) {
            return new JsonResponse(['message' => 'Dit document hangt al aan de zending.', 'code' => 'duplicate'], 409);
        }
        /** @var User $actor */
        $actor = $request->user();
        $file = $request->file('file');
        $original = $file instanceof UploadedFile ? $file->getClientOriginalName() : '';
        $label = trim($request->string('name')->toString());
        $name = $label !== '' ? $label : ($original !== '' ? $original : 'Document.pdf');
        $name = mb_substr(preg_replace('/[\x00-\x1F"\\\\\/]/u', '', $name) ?? 'Document.pdf', 0, 200);
        ShipmentDocument::query()->create([
            'shipment_id' => $shipment->id, 'name' => $name, 'size' => strlen($bytes), 'content_hash' => $hash,
            'data' => Crypt::encryptString($bytes), 'with_transport_order' => false, 'created_by' => $actor->id,
        ]);
        $audit->record('purchasing.shipment_document_stored', $actor->id, ['shipment' => $shipment->number, 'size' => strlen($bytes)]);

        return new JsonResponse($data->detail($shipment), 201);
    }

    public function show(ShipmentDocument $document): Response
    {
        $file = ShipmentDocument::query()->select(['id', 'name', 'data'])->findOrFail($document->id);

        return new Response(Crypt::decryptString($file->data), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.str_replace(['"', '\\', "\r", "\n"], '', $file->name).'"',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function update(Request $request, ShipmentDocument $document, ShipmentData $data): JsonResponse
    {
        $input = $request->validate(['with_transport_order' => ['required', 'boolean']]);
        $document->forceFill(['with_transport_order' => (bool) $input['with_transport_order']])->save();

        return new JsonResponse($data->detail(Shipment::query()->findOrFail($document->shipment_id)));
    }

    public function destroy(Request $request, ShipmentDocument $document, ShipmentData $data, AuditLog $audit): JsonResponse
    {
        $shipment = Shipment::query()->findOrFail($document->shipment_id);
        $document->delete();
        $audit->record('purchasing.shipment_document_deleted', $request->user()?->id, ['shipment' => $shipment->number]);

        return new JsonResponse($data->detail($shipment));
    }
}
