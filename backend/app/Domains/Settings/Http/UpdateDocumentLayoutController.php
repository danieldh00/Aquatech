<?php

namespace App\Domains\Settings\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Settings\DocumentLayout;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/** Saves the document layout. The audit log names the choices and a changed IBAN (its last four characters), never the logo itself. */
final class UpdateDocumentLayoutController
{
    public function __invoke(DocumentLayoutRequest $request, DocumentLayout $layout, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $kind = $request->kind();
        $ibanChanged = $request->ibanChanges();
        $layout->save($request->layout(), $kind);
        $saved = $layout->get($kind);
        $audit->record('document_layout.updated', $actor->id, [
            'kind' => $kind,
            'logo_mode' => $saved['logoMode'],
            'header_style' => $saved['headerStyle'],
            'font' => $saved['font'],
            ...($ibanChanged ? ['iban_changed' => true, 'iban_end' => substr((string) preg_replace('/\s+/', '', (string) $saved['companyIban']), -4)] : []),
        ]);

        return ShowDocumentLayoutController::answer($layout, $kind);
    }
}
