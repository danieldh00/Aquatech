<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Quotes\Pdf\QuotePdf;
use App\Domains\Quotes\PublicQuoteView;
use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteBook;
use App\Domains\Quotes\QuoteFlow;
use App\Domains\Quotes\QuoteLink;
use App\Domains\Quotes\Terms\QuoteTermsFiles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The public quote page of the customer, without sign-in (ADR 0070). The token travels only in the header
 * `X-Offerte-Token`, never in the address; an unknown, withdrawn or expired link is 404. Every answer is `no-store`.
 */
final class PublicQuoteController
{
    public function __construct(private readonly QuoteBook $book, private readonly PublicQuoteView $view) {}

    public function show(Request $request, QuoteFlow $flow): JsonResponse
    {
        $quote = $this->quote($request);
        $flow->viewed($quote);

        return $this->json($this->view->of($quote));
    }

    public function preview(PublicOptionsRequest $request): JsonResponse
    {
        return $this->json($this->book->previewOptions($this->quote($request), $request->options()));
    }

    public function respond(RespondQuoteRequest $request, QuoteFlow $flow): JsonResponse
    {
        $quote = $this->quote($request);
        $done = $flow->respond($quote, $request->answer(), [
            'ip' => (string) $request->ip(),
            'user_agent' => (string) $request->userAgent(),
        ]);

        return $this->json($this->view->of($done));
    }

    /** "Vraag een nieuwe offerte aan" on an expired quote (Melding: TAK-0541). */
    public function renewal(Request $request, QuoteFlow $flow): JsonResponse
    {
        return $this->json($this->view->of($flow->requestRenewal($this->quote($request))));
    }

    public function pdf(Request $request, QuotePdf $pdf): Response
    {
        $response = QuotePdfController::response($pdf, $this->quote($request));
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }

    /** The general terms (PDF) that go with the quote (Melding: TAK-0400). */
    public function terms(Request $request): Response
    {
        $response = QuoteTermsFiles::response(QuoteTermsFiles::of($this->quote($request)));
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }

    private function quote(Request $request): Quote
    {
        $token = $request->header('X-Offerte-Token');
        $found = is_string($token) ? QuoteLink::find($token) : null;
        if ($found === null) {
            throw new NotFoundHttpException;
        }

        return $this->book->fresh($found->id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function json(array $data): JsonResponse
    {
        return new JsonResponse($data, 200, ['Cache-Control' => 'no-store', 'Referrer-Policy' => 'no-referrer']);
    }
}
