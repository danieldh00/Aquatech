<?php

namespace App\Domains\Website\Forms;

use App\Domains\Audit\AuditLog;
use App\Domains\Inquiries\Inquiries;
use App\Domains\Inquiries\Inquiry;
use App\Domains\Inquiries\InquiryPush;
use App\Domains\Website\Pages\DatabasePages;
use App\Domains\Website\Support\VisitorNetwork;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Receives the contact and the quote form of the website and keeps them as an aanvraag (ADR 0191, 0196). Those pages come from
 * the cache, so there is no session. The mails follow through the queue: the visitor does not wait for them.
 */
final class ContactController
{
    /** The address of the old site. */
    public const string PATH = '/contact/vraag/indienen';

    /** In ten minutes from one visitor. */
    private const int MAX_PER_VISITOR = 5;

    /** In an hour for the whole site. The photos have their own limit, because of the room they take. */
    private const int MAX_TOTAL = 300;

    private const int MAX_PHOTOS = 60;

    private const string NOT_CHECKED = 'Uw bericht is niet verstuurd: de controle tegen spam is niet gelukt. Probeer het nog eens of bel ons.';

    private const string TOO_MANY = 'Het formulier is te vaak verstuurd. Probeer het later opnieuw of bel ons.';

    public function __invoke(ContactRequest $request, AddressHelp $addresses, Turnstile $turnstile, Inquiries $inquiries, ContactMails $mails, AuditLog $audit, InquiryPush $push): JsonResponse|RedirectResponse|Response
    {
        if ($request->isFromProgram()) {
            return $this->thanks($request);
        }
        if (! $this->allows('website-contact:'.VisitorNetwork::of($request), self::MAX_PER_VISITOR, 600)) {
            return $request->refuse(['form' => [self::TOO_MANY]], 429);
        }
        // Before the limit of the whole site, so that programs cannot use that up for the visitors.
        if (! $turnstile->passes($request)) {
            // Turnstile needs JavaScript. Who has none must hear that the form did not arrive.
            return $request->expectsJson()
                ? $request->refuse(['form' => [self::NOT_CHECKED]], 422)
                : response(self::NOT_CHECKED.' Dit formulier heeft JavaScript nodig.', 422, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }
        if (! $this->allows('website-contact', self::MAX_TOTAL, 3600)) {
            return $request->refuse(['form' => [self::TOO_MANY]], 429);
        }
        $photo = $request->photo();
        if ($photo !== null && ! $this->allows('website-contact-photo', self::MAX_PHOTOS, 3600)) {
            return $request->refuse(['photo' => ['Op dit moment kan er geen foto mee. Verstuur het formulier zonder foto.']], 429);
        }

        $inquiry = $inquiries->receiveOnce(Inquiry::SERVICE, (string) Str::uuid7(), $request->inquiry($addresses), CarbonImmutable::now(), $photo?->getContent());
        $audit->record('aanvraag_ontvangen', null, ['inquiry_id' => $inquiry->id, 'number' => $inquiry->number()]);
        // The aanvraag is safe, so a mail that cannot be queued is no reason to tell the visitor that it failed.
        rescue(static fn () => $mails->queue($inquiry));
        $push->arrived($inquiry);

        return $this->thanks($request);
    }

    private function allows(string $key, int $most, int $seconds): bool
    {
        return (bool) RateLimiter::attempt($key, $most, static fn (): bool => true, $seconds);
    }

    /** A program gets the same answer as a person. */
    private function thanks(ContactRequest $request): JsonResponse|RedirectResponse
    {
        $path = '/'.DatabasePages::THANKS;

        return $request->expectsJson() ? response()->json(['redirect' => $path]) : redirect($path);
    }
}
