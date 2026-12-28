<?php

namespace App\Domains\Webshop\Storefront\Forms;

use App\Domains\Logboek\AppLog;
use App\Domains\Webshop\Accounts\AccountLimit;
use App\Domains\Webshop\Orders\OrderInvoices;
use App\Domains\Webshop\Orders\OrderPayments;
use App\Domains\Webshop\Orders\OrderRefused;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\Storefront\ProfilePageController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Paying an order online and its invoice, handled by Laravel instead of the old storefront (Melding: TAK-0181):
 * GET /bestelling/{id}/betalen/ sends the visitor to the payment page of Mollie (the open payment, or a new one) and
 * GET /bestelling/{id}/factuur.pdf gives the final invoice. Same access, limits, redirects and texts as the storefront
 * handlers with the webshop API (storefront.js, api-web-orders.js createApiPayments, api-order-invoices.js): the
 * signed-in customer's own order, or a guest order whose token this browser remembers.
 */
final class OrderPaymentFormController
{
    /** Payment starts per visitor per hour (payLimiter in the storefront). */
    public const int MAX_PER_HOUR = 40;

    /**
     * The services are resolved per request (app()): the router keeps controller instances, so services that read
     * settings must not be kept in the constructor.
     */
    public function __construct(private readonly ShopFormPages $pages) {}

    /**
     * Starts or resumes the online payment and redirects to it.
     *
     * @param  Request  $request  The visit.
     * @param  string  $id  The order id from the address.
     * @return Response A redirect to Mollie or back to the order page, a page without access, or the limit as text.
     */
    public function pay(Request $request, string $id): Response
    {
        if (! str_ends_with((string) parse_url($request->getRequestUri(), PHP_URL_PATH), '/')) {
            return ProfilePageController::relative('betalen/', 302);
        }
        $visitor = app(ShopVisitor::class);
        if (! $visitor->orderingOn()) {
            return self::noStore($this->pages->notFound($request, '../'));
        }
        $access = $visitor->orderAccess($request, $id);
        if ($access === null) {
            return self::noStore($this->pages->noOrderAccess($request, '../../../'));
        }
        if (AccountLimit::exceeded('shop-pay:'.ShopFormInput::clientKey((string) $request->ip()), self::MAX_PER_HOUR, 3600)) {
            return self::noStore(response('Te veel pogingen vanaf dit adres. Probeer het later opnieuw.', 429, ['Content-Type' => 'text/plain; charset=utf-8']));
        }

        return self::noStore(self::redirectFor($this->start($access['order'])));
    }

    /**
     * The PDF of the final invoice of the order, as a download.
     *
     * @param  Request  $request  The visit.
     * @param  string  $id  The order id from the address.
     * @return Response The PDF, or "Geen factuur gevonden." with 404.
     */
    public function invoice(Request $request, string $id): Response
    {
        $visitor = app(ShopVisitor::class);
        if (! $visitor->orderingOn()) {
            return self::noStore($this->pages->notFound($request, '../'));
        }
        // Without access the storefront with the webshop API never knows whether the order is a guest's, so it does not
        // send the visitor to the login: the answer is the same as for an order without invoice.
        $access = $visitor->orderAccess($request, $id);
        $pdf = $access === null ? null : app(OrderInvoices::class)->pdfFor($access['order']->id);
        if ($pdf === null) {
            return response('Geen factuur gevonden.', 404, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store']);
        }

        return response($pdf['body'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.preg_replace('/[^A-Za-z0-9._-]/', '_', $pdf['name']).'"',
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Starts the payment as the API route did for the storefront, and says how it went in the storefront's terms.
     *
     * @return array{checkoutUrl?: string, paid?: bool, soldOut?: bool, status?: int}
     */
    private function start(WebOrder $order): array
    {
        try {
            return ['checkoutUrl' => app(OrderPayments::class)->start($order)];
        } catch (OrderRefused $refused) {
            return match (true) {
                $refused->status === 409 && $refused->reason === 'already_paid' => ['paid' => true],
                $refused->status === 409 && $refused->reason === 'cart_not_orderable' => ['soldOut' => true],
                $refused->status >= 500 => ['status' => 502],
                default => ['status' => $refused->status],
            };
        } catch (Throwable $error) {
            // The API answered 500 here, which the storefront showed as "payment page not reachable".
            Log::error('Webshop payment start failed', ['order' => $order->number, 'error' => AppLog::describe($error)]);

            return ['status' => 502];
        }
    }

    /**
     * The redirect for the outcome, in the storefront's order: paid, the payment page, unreachable, sold out, else the order.
     *
     * @param  array{checkoutUrl?: string, paid?: bool, soldOut?: bool, status?: int}  $outcome
     */
    private static function redirectFor(array $outcome): Response
    {
        if ($outcome['paid'] ?? false) {
            return ProfilePageController::relative('../?betaald=1', 303);
        }
        $url = $outcome['checkoutUrl'] ?? '';
        if (str_starts_with($url, 'https://')) {
            return response('', 302, ['Location' => $url]);
        }
        if (($outcome['status'] ?? null) === 502) {
            return ProfilePageController::relative('../?betaalfout=1', 303);
        }
        if ($outcome['soldOut'] ?? false) {
            return ProfilePageController::relative('../?betaalfout=2', 303);
        }

        return ProfilePageController::relative('../', 303);
    }

    /** The answer, never kept by a cache (Cache-Control: no-store, as the storefront sets it first). */
    private static function noStore(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
