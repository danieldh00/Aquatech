<?php

namespace App\Domains\Settings\Http;

use App\Domains\Settings\CompanyProfile;
use App\Domains\Settings\DocumentFrames;
use App\Domains\Settings\DocumentLayout;
use App\Domains\Settings\DocumentSamplePdf;
use Illuminate\Http\Response;

/**
 * POST /api/admin/document-layout/preview: a sample PDF in the layout of the form (not saved), checked like a save.
 * Nothing is stored; the company block of the form is in the header, empty fields show the general company details.
 */
final class PreviewDocumentLayoutController
{
    public function __invoke(DocumentLayoutRequest $request, DocumentFrames $frames, CompanyProfile $company): Response
    {
        $layout = $request->layout();
        $pdf = DocumentSamplePdf::make($frames->makeWith('Voorbeeld', $layout, CompanyProfile::with($company->get(), DocumentLayout::companyOf($layout))));

        return new Response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="voorbeeld.pdf"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
