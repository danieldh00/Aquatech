<?php

namespace App\Domains\Inquiries\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Inquiries\Inquiries;
use App\Domains\Inquiries\Inquiry;
use App\Domains\Inquiries\InquiryPhoto;
use App\Domains\Inquiries\Mail\InquiryConversation;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/** Aanvragen for staff (ADR 0191): the list per site, one aanvraag, and what staff change on it. */
final class InquiriesController
{
    public function __construct(private readonly Inquiries $inquiries, private readonly AuditLog $audit) {}

    public function index(ListInquiriesRequest $request): JsonResponse
    {
        $page = $this->inquiries->page($request->filter(), $request->user());
        $items = [];
        foreach ($page->items() as $inquiry) {
            $items[] = Inquiries::summary($inquiry);
        }

        return new JsonResponse(['items' => $items, 'total' => $page->total(), 'kinds' => Inquiry::KINDS, 'statuses' => Inquiry::STATUSES], 200, ['Cache-Control' => 'no-store']);
    }

    public function show(Inquiry $inquiry): JsonResponse
    {
        return new JsonResponse(['inquiry' => Inquiries::describe($inquiry), 'people' => Inquiries::people(), 'statuses' => Inquiry::STATUSES, 'reply_blocked' => InquiryConversation::blocked($inquiry)], 200, ['Cache-Control' => 'no-store']);
    }

    /** The photo as the visitor sent it: on the screen, or as a download for a type a browser may not show. */
    public function photo(Inquiry $inquiry): Response
    {
        $photo = $inquiry->photo ?? abort(404);
        $extension = InquiryPhoto::TYPES[$photo->mime] ?? 'bin';

        return new Response($photo->bytes(), 200, [
            'Content-Type' => $photo->mime, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=3600',
            'Content-Disposition' => ($photo->mime === 'image/heic' ? 'attachment' : 'inline').'; filename="'.$inquiry->number().'.'.$extension.'"',
        ]);
    }

    public function update(UpdateInquiryRequest $request, Inquiry $inquiry): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $changed = $this->inquiries->update($inquiry, $request->fields(), $user);
        $this->audit->record('aanvraag_bijgewerkt', $user->id, ['inquiry_id' => $changed->id, 'number' => $changed->number(), 'status' => $changed->status]);

        return new JsonResponse(['inquiry' => Inquiries::describe($changed)]);
    }
}
