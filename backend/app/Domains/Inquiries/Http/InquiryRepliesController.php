<?php

namespace App\Domains\Inquiries\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Inquiries\Inquiries;
use App\Domains\Inquiries\Inquiry;
use App\Domains\Inquiries\InquiryFile;
use App\Domains\Inquiries\InquiryMessage;
use App\Domains\Inquiries\Mail\InquiryConversation;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The conversation of an aanvraag (ADR 0193): a reply by mail, trying again, and the files that customers send. */
final class InquiryRepliesController
{
    public function __construct(private readonly InquiryConversation $conversation, private readonly AuditLog $audit) {}

    public function store(ReplyInquiryRequest $request, Inquiry $inquiry): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $message = $this->conversation->reply($inquiry, $request->message(), $request->string('status')->toString(), $user);
        $this->audit->record('aanvraag_beantwoord', $user->id, ['inquiry_id' => $inquiry->id, 'number' => $inquiry->number(), 'message_id' => $message->id]);

        return new JsonResponse(['inquiry' => Inquiries::describe($inquiry->refresh())], 201);
    }

    public function retry(Request $request, Inquiry $inquiry, string $message): JsonResponse
    {
        $stuck = $inquiry->messages()->whereKey($message)->firstOrFail();
        $blocked = InquiryConversation::blocked($inquiry);
        abort_if($blocked !== null, 409, (string) $blocked);
        abort_unless(InquiryConversation::canRetry($stuck), 409, 'Dit antwoord is al verstuurd of wordt nu verstuurd.');
        $this->conversation->retry($stuck);

        return new JsonResponse(['inquiry' => Inquiries::describe($inquiry)]);
    }

    /** Always a download with a neutral type: a file of a stranger never opens inside the Hub. */
    public function file(Inquiry $inquiry, string $file): Response
    {
        $found = InquiryFile::query()->whereKey($file)->whereIn('inquiry_message_id', InquiryMessage::query()->where('inquiry_id', $inquiry->id)->select('id'))->firstOrFail();
        $plain = (string) preg_replace('/[^A-Za-z0-9._ -]/', '_', $found->name);

        return new Response($found->bytes(), 200, [
            'Content-Type' => 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
            'Content-Disposition' => 'attachment; filename="'.$plain."\"; filename*=UTF-8''".rawurlencode($found->name),
        ]);
    }
}
