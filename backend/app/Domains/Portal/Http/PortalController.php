<?php

namespace App\Domains\Portal\Http;

use App\Domains\Invoices\InvoiceBook;
use App\Domains\Invoices\InvoiceSettings;
use App\Domains\Invoices\Pdf\InvoicePdf;
use App\Domains\Portal\CustomerPortal;
use App\Domains\Quotes\Http\PublicOptionsRequest;
use App\Domains\Quotes\Http\QuotePdfController;
use App\Domains\Quotes\Http\RespondQuoteRequest;
use App\Domains\Quotes\Pdf\QuotePdf;
use App\Domains\Quotes\PublicQuoteView;
use App\Domains\Quotes\QuoteBook;
use App\Domains\Quotes\QuoteFlow;
use App\Domains\Quotes\Terms\QuoteTermsFiles;
use App\Domains\WorkOrders\AppointmentMailer;
use App\Domains\WorkOrders\Appointments;
use App\Domains\WorkOrders\WorkOrderPhotos;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Mijn portaal (ADR 0083): the routes of a signed-in customer. Every route looks the customer up from the account and
 * every record by that customer; a record of someone else is a 404, never a 403, so nothing leaks about its existence.
 */
final class PortalController
{
    public function __construct(private readonly CustomerPortal $portal, private readonly InvoiceSettings $invoiceSettings, private readonly PublicQuoteView $quoteView) {}

    /** GET /api/portal */
    public function overview(Request $request): JsonResponse
    {
        $customer = $this->portal->requireCustomer($this->user($request));
        $profile = $this->invoiceSettings->profile();

        return $this->json([
            'customer' => ['name' => $customer->name],
            'contact' => [
                'company_name' => $profile['company_name'], 'address' => $profile['address'], 'email' => $profile['email'],
                'phone' => $profile['phone'], 'website' => $profile['website'],
            ],
            ...$this->portal->overview($customer),
        ]);
    }

    /** GET /api/portal/workorders/{id} */
    public function workOrder(Request $request, string $id): JsonResponse
    {
        return $this->json($this->portal->workOrder($this->portal->requireCustomer($this->user($request)), $id));
    }

    /** GET /api/portal/workorders/{id}/photos/{photo}: only a photo the company shares with the customer. */
    public function photo(Request $request, string $id, string $photo, WorkOrderPhotos $photos): Response
    {
        $workOrder = $this->portal->ownWorkOrder($this->portal->requireCustomer($this->user($request)), $id);
        $shared = array_filter($photos->list($workOrder->id, true), fn (array $item): bool => $item['id'] === $photo);
        $file = $shared === [] ? null : $photos->file($photo, $request->boolean('thumb'), $workOrder->id);
        if ($file === null) {
            throw new NotFoundHttpException;
        }

        return new Response($file['bytes'], 200, [
            'Content-Type' => $file['mime'], 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** POST /api/portal/workorders/{id}/appointment: confirm, or ask another moment. */
    public function appointment(PortalAppointmentRequest $request, string $id, Appointments $appointments, AppointmentMailer $mailer): JsonResponse
    {
        $user = $this->user($request);
        $workOrder = $this->portal->ownWorkOrder($this->portal->requireCustomer($user), $id);
        $answer = $request->answer();
        $done = $appointments->respond($workOrder, $answer['answer'], $answer['name'] ?? $user->name, $answer['reason'], [
            'via' => 'portaal', 'user_id' => $user->id, 'ip' => (string) $request->ip(), 'user_agent' => (string) $request->userAgent(),
        ]);
        $mailer->notifyAnswered($done);

        return $this->json($this->portal->appointmentOf($done));
    }

    /** GET /api/portal/quotes/{id}: the quote as the public page shows it. */
    public function quote(Request $request, string $id, QuoteBook $book, QuoteFlow $flow): JsonResponse
    {
        $quote = $book->fresh($this->portal->ownQuote($this->portal->requireCustomer($this->user($request)), $id)->id);
        $flow->viewed($quote);

        return $this->json($this->quoteView->of($quote));
    }

    /** POST /api/portal/quotes/{id}/preview: the totals for a choice of optional lines. */
    public function quotePreview(PublicOptionsRequest $request, string $id, QuoteBook $book): JsonResponse
    {
        $quote = $book->fresh($this->portal->ownQuote($this->portal->requireCustomer($this->user($request)), $id)->id);

        return $this->json($book->previewOptions($quote, $request->options()));
    }

    /** POST /api/portal/quotes/{id}/respond: accept (name, terms, signature) or reject, as the account holder. */
    public function quoteRespond(RespondQuoteRequest $request, string $id, QuoteBook $book, QuoteFlow $flow): JsonResponse
    {
        $user = $this->user($request);
        $quote = $book->fresh($this->portal->ownQuote($this->portal->requireCustomer($user), $id)->id);
        $done = $flow->respond($quote, $request->answer(), [
            'ip' => (string) $request->ip(), 'user_agent' => (string) $request->userAgent(), 'via' => 'portaal', 'user_id' => $user->id,
        ]);

        return $this->json($this->quoteView->of($done));
    }

    /** POST /api/portal/quotes/{id}/renewal: asks for a new quote after this one expired. */
    public function quoteRenewal(Request $request, string $id, QuoteFlow $flow): JsonResponse
    {
        return $this->json($this->quoteView->of($flow->requestRenewal($this->portal->ownQuote($this->portal->requireCustomer($this->user($request)), $id))));
    }

    /** GET /api/portal/quotes/{id}/pdf */
    public function quotePdf(Request $request, string $id, QuoteBook $book, QuotePdf $pdf): Response
    {
        $quote = $book->fresh($this->portal->ownQuote($this->portal->requireCustomer($this->user($request)), $id)->id);

        return QuotePdfController::response($pdf, $quote);
    }

    /** GET /api/portal/quotes/{id}/terms: the general terms (PDF) that go with the quote. */
    public function quoteTerms(Request $request, string $id, QuoteBook $book): Response
    {
        return QuoteTermsFiles::response(QuoteTermsFiles::of($book->fresh($this->portal->ownQuote($this->portal->requireCustomer($this->user($request)), $id)->id)));
    }

    /** GET /api/portal/invoices/{id}/pdf */
    public function invoicePdf(Request $request, string $id, InvoiceBook $book, InvoicePdf $pdf): Response
    {
        $invoice = $book->fresh($this->portal->ownInvoice($this->portal->requireCustomer($this->user($request)), $id)->id);

        return new Response($pdf->render($invoice), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.InvoicePdf::fileName($invoice).'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        if (! $user instanceof User) {
            throw new NotFoundHttpException;
        }

        return $user;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function json(array $data): JsonResponse
    {
        return new JsonResponse($data, 200, ['Cache-Control' => 'no-store']);
    }
}
