<?php

namespace App\Domains\Settings\Http;

use App\Domains\Settings\DocumentFrames;
use App\Domains\Settings\DocumentSamplePdf;
use Illuminate\Http\Response;

/**
 * POST /api/admin/document-layout/preview: a sample PDF in the layout of the form (not saved), checked like a save.
 * Nothing is stored and no organisation data is in the page.
 */
final class PreviewDocumentLayoutController
{
    public function __invoke(DocumentLayoutRequest $request, DocumentFrames $frames): Response
    {
        $pdf = DocumentSamplePdf::make($frames->makeWith('Voorbeeld', $request->layout()));

        return new Response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="voorbeeld.pdf"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
