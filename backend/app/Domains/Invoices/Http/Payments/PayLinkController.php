<?php

namespace App\Domains\Invoices\Http\Payments;

use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\InvoiceBook;
use App\Domains\Invoices\Payments\InvoicePayments;
use App\Domains\Webshop\Orders\PaymentProviderError;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The pay link from the invoice mail (public, throttled, ADR 0053): the customer clicks, lands on the payment page of
 * Mollie without signing in, and after paying on a short confirmation page. The link is a signature over the
 * invoice; what is to pay always comes from the invoice itself. Never other data of the customer.
 */
final class PayLinkController
{
    private const array HEADERS = ['Cache-Control' => 'no-store', 'Referrer-Policy' => 'no-referrer', 'X-Robots-Tag' => 'noindex'];

    public function __invoke(Request $request, InvoicePayments $payments, InvoiceBook $book, string $invoice, string $signature): Response|RedirectResponse
    {
        $found = $payments->fromLink($invoice, $signature);
        if ($found === 'expired') {
            return self::page(410, 'Deze betaallink is verlopen', 'Neem contact met ons op voor een nieuwe link.');
        }
        if (! $found instanceof Invoice) {
            return self::page(404, 'Betaallink niet gevonden', 'Controleer of u de volledige link uit de e-mail hebt gebruikt.');
        }

        if ($request->query('teruggekeerd') === '1') {
            try {
                $payments->sync($found);
            } catch (PaymentProviderError) {
                return self::page(502, 'Betaalstatus niet te controleren', 'We kunnen de status van uw betaling nu niet opvragen. Is de betaling gelukt, dan verwerken we haar vanzelf.');
            }
            $fresh = $book->fresh($found->id);

            return $fresh->status === Invoice::PAID
                ? self::page(200, 'Bedankt, uw betaling is ontvangen', 'Factuur '.$fresh->number.' is betaald.')
                : self::page(200, 'Uw betaling is nog niet bevestigd', 'Is de betaling gelukt, dan ziet u de factuur zo als betaald. Anders kunt u de link uit de e-mail opnieuw gebruiken.');
        }
        if ($found->status === Invoice::PAID) {
            return self::page(200, 'Deze factuur is al betaald', 'Factuur '.$found->number.' is betaald, dank u wel.');
        }
        if ($found->credited_at !== null) {
            return self::page(409, 'Deze factuur is gecrediteerd', 'U hoeft niets meer te betalen. Heeft u vragen, neem dan contact met ons op.');
        }
        if (! $payments->canPay($found)) {
            return self::page(409, 'Online betalen is niet mogelijk', 'Betaal deze factuur op de manier die in de e-mail of op de factuur staat.');
        }

        // Back after paying: an address from the public address in Beheer, never from the Host header.
        $return = $payments->origin().InvoicePayments::linkPath($found->id, $signature).'?teruggekeerd=1';
        $started = $payments->start($found, $return);
        if (($started['paid'] ?? false) === true) {
            return self::page(200, 'Deze factuur is al betaald', 'Factuur '.$found->number.' is betaald, dank u wel.');
        }
        if (isset($started['checkout_url'])) {
            return new RedirectResponse($started['checkout_url'], 302, self::HEADERS);
        }

        return self::page($started['status'] ?? 502, 'Betalen lukt nu niet', $started['error'] ?? 'Probeer het later opnieuw.');
    }

    /** A small page of its own (no scripts, no style sheets). */
    private static function page(int $status, string $title, string $text): Response
    {
        $html = '<!doctype html><html lang="nl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            .'<meta name="robots" content="noindex"><title>'.e($title).'</title></head><body><main><h1>'.e($title).'</h1><p>'.e($text).'</p></main></body></html>';

        return new Response($html, $status, [...self::HEADERS, 'Content-Type' => 'text/html; charset=utf-8']);
    }
}
