<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Invoices\InvoiceSettings;
use App\Domains\Quotes\Pdf\QuotePdf;
use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteBook;
use App\Domains\Quotes\QuoteData;
use App\Domains\Quotes\QuoteFlow;
use App\Domains\Quotes\QuoteLink;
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
    public function __construct(private readonly QuoteBook $book, private readonly InvoiceSettings $invoiceSettings) {}

    public function show(Request $request, QuoteFlow $flow): JsonResponse
    {
        $quote = $this->quote($request);
        $flow->viewed($quote);

        return $this->json($this->publicData($quote));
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

        return $this->json($this->publicData($done));
    }

    public function pdf(Request $request, QuotePdf $pdf): Response
    {
        $response = QuotePdfController::response($pdf, $this->quote($request));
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
     * @return array<string, mixed>
     */
    private function publicData(Quote $quote): array
    {
        $profile = $this->invoiceSettings->profile();
        $company = [];
        foreach (['name' => 'company_name', 'address' => 'address', 'email' => 'email', 'phone' => 'phone', 'website' => 'website', 'kvk' => 'kvk', 'vat_number' => 'vat_number', 'iban' => 'iban'] as $key => $field) {
            $company[$key] = $profile[$field] !== '' ? $profile[$field] : null;
        }

        return QuoteData::public($quote, $company);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function json(array $data): JsonResponse
    {
        return new JsonResponse($data, 200, ['Cache-Control' => 'no-store', 'Referrer-Policy' => 'no-referrer']);
    }
}
