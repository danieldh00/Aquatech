<?php

namespace App\Domains\Inquiries\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Inquiries\Inquiries;
use App\Domains\Inquiries\InquiryPush;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/site-inquiries/<site>: a site passes on what a visitor asked (Melding: TAK-0622, ADR 0191). The token of the
 * site decides which list it lands in. Sending the same key again gives the number it already has (200 instead of 201),
 * so a site can simply try again until it gets an answer.
 */
final class ReceiveInquiryController
{
    public function __invoke(ReceiveInquiryRequest $request, string $site, Inquiries $inquiries, AuditLog $audit, InquiryPush $push): JsonResponse
    {
        $inquiry = $inquiries->receiveOnce($site, $request->key(), $request->inquiry(), $request->sentAt(), $request->photoBytes());
        if ($inquiry->wasRecentlyCreated) {
            $audit->record('aanvraag_ontvangen', null, ['inquiry_id' => $inquiry->id, 'number' => $inquiry->number()]);
            $push->arrived($inquiry);
        }

        return new JsonResponse(['number' => $inquiry->number()], $inquiry->wasRecentlyCreated ? 201 : 200, ['Cache-Control' => 'no-store']);
    }
}
