<?php

namespace App\Domains\Webshop\Storefront\Forms;

use App\Domains\Quotes\Pdf\QuotePdf;
use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteBook;
use App\Domains\Quotes\QuoteFlow;
use App\Domains\Quotes\QuoteRefused;
use App\Domains\Quotes\Terms\QuoteTermsFiles;
use App\Domains\Webshop\Accounts\AccountLimit;
use App\Domains\Webshop\Http\Accounts\AcceptShopQuoteRequest;
use App\Domains\Webshop\Storefront\ProfilePageController;
use App\Models\User;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mijn account > Offertes (TAK-0044): the PDF of a quote and "Akkoord, bestellen", handled by Laravel instead of the old
 * storefront (Melding: TAK-0176). Same rules as the shop quote API (ShopQuoteController): only a signed-in business
 * customer, only the own quotes that are not a draft, only while the module webshop-offerte is on; the acceptance is the
 * normal one (QuoteFlow), so the order at the quote prices follows by itself. Same answers as the old storefront routes.
 */
final class ShopQuoteFormController
{
    /** PDFs per account per minute (as the quote-pdf bucket of the shop API). */
    public const MAX_PDF_PER_MINUTE = 20;

    /** Acceptances per account per minute (as the quote-accept bucket of the shop API). */
    public const MAX_ACCEPT_PER_MINUTE = 10;

    public function __construct(
        private readonly ShopVisitor $visitor,
        private readonly ShopFormPages $pages,
        private readonly QuoteBook $book,
        private readonly QuoteFlow $flow,
    ) {}

    /**
     * The quote as PDF download (GET /account/offertes/{id}/offerte.pdf).
     */
    public function pdf(Request $request, string $id, QuotePdf $pdf): Response
    {
        return $this->download($request, $id, static fn (Quote $quote): array => [$pdf->render($quote), QuotePdf::fileName($quote)]);
    }

    /**
     * The general terms (PDF) that go with the quote (GET /account/offertes/{id}/voorwaarden.pdf, Melding: TAK-0400).
     */
    public function terms(Request $request, string $id): Response
    {
        return $this->download($request, $id, static function (Quote $quote): ?array {
            $file = QuoteTermsFiles::of($quote);

            return $file === null ? null : [QuoteTermsFiles::bytes($file), $file->name];
        });
    }

    /**
     * @param  \Closure(Quote): (array{0: string, 1: string}|null)  $file  the PDF and its name; null = there is none
     */
    private function download(Request $request, string $id, \Closure $file): Response
    {
        if (! $this->visitor->orderingOn()) {
            return $this->pages->notFound($request, '../../../');
        }
        $user = $this->visitor->user($request);
        if ($user === null) {
            return ProfilePageController::relative('../../../inloggen/', 303);
        }
        $state = $this->own($user, $id);
        if ($state === 'not_found') {
            return $this->pages->notFound($request, '../../../');
        }
        if (! $state instanceof Quote || AccountLimit::exceeded('shop-quote-pdf:'.$user->id, self::MAX_PDF_PER_MINUTE, 60)) {
            return ProfilePageController::relative('../?melding=fout', 303);
        }
        $found = $file($state);
        if ($found === null) {
            return $this->pages->notFound($request, '../../../');
        }
        $name = (string) preg_replace('/[^A-Za-z0-9._-]/', '_', $found[1]);

        return response($found[0], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    /**
     * "Akkoord, bestellen" (POST /account/offertes/{id}/akkoord): fields version, terms (ja), delivery_address and project_note.
     */
    public function accept(Request $request, string $id): Response
    {
        if (ProfilePageController::crossSite($request)) {
            return ShopFormPages::crossSite();
        }
        if (! $this->visitor->orderingOn()) {
            return $this->pages->notFound($request, '../../../../');
        }
        $user = $this->visitor->user($request);
        if ($user === null) {
            return ProfilePageController::relative('../../../../inloggen/', 303);
        }
        $outcome = $this->respond($request, $user, $id);
        if ($outcome === 'not_found') {
            return $this->pages->notFound($request, '../../../../');
        }

        return ProfilePageController::relative('../?melding='.$outcome, 303);
    }

    /**
     * Accepts the quote and says how it went: akkoord, invalid, changed, expired, answered, failed or not_found.
     */
    private function respond(Request $request, User $user, string $id): string
    {
        if (preg_match(ShopVisitor::ORDER_ID, $id) !== 1) {
            return 'not_found';
        }
        if (self::text($request, 'terms') !== 'ja') {
            return 'invalid';
        }
        $state = $this->own($user, $id);
        if (! $state instanceof Quote) {
            return $state === 'not_found' ? 'not_found' : 'failed';
        }
        if (AccountLimit::exceeded('shop-quote-accept:'.$user->id, self::MAX_ACCEPT_PER_MINUTE, 60)) {
            return 'failed';
        }
        $version = mb_substr(self::text($request, 'version'), 0, 64);
        $address = AcceptShopQuoteRequest::clean(mb_substr(trim(self::text($request, 'delivery_address')), 0, 400));
        $note = AcceptShopQuoteRequest::clean(mb_substr(trim(self::text($request, 'project_note')), 0, 300));
        if ($version === '' || ! AcceptShopQuoteRequest::addressReadable($address)) {
            return 'invalid';
        }
        try {
            $this->flow->respond($state, [
                'answer' => Quote::ACCEPTED, 'name' => $user->name, 'terms' => true, 'signature' => null, 'options' => [], 'reason' => null,
                'version' => $version,
            ], [
                'ip' => (string) $request->ip(), 'user_agent' => (string) $request->userAgent(), 'via' => 'webshop', 'user_id' => $user->id,
                'extra' => ['order_address' => $address, 'order_note' => $note],
            ]);
        } catch (QuoteRefused $refused) {
            // In the order the old storefront read the API answer: 404, then 422, then the code.
            if ($refused->status === 404) {
                return 'not_found';
            }
            if ($refused->status === 422) {
                return 'invalid';
            }

            return in_array($refused->reason, ['changed', 'expired', 'answered'], true) ? (string) $refused->reason : 'failed';
        }

        return 'akkoord';
    }

    /**
     * The customer's own quote that is not a draft, with its lines; 'not_found' for an unknown one (or the module off) and
     * 'business_only' when the account is not a business customer (the shop API answers 403 there).
     */
    private function own(User $user, string $id): Quote|string
    {
        if (preg_match(ShopVisitor::ORDER_ID, $id) !== 1 || ! $this->visitor->quotesOn()) {
            return 'not_found';
        }
        $customer = $this->visitor->customer($user);
        if ($customer === null || ! $customer['buyer']->isBusiness()) {
            return 'business_only';
        }
        $found = Quote::query()->select(['id'])->where('customer_id', $customer['id'])->where('status', '<>', Quote::DRAFT)->whereNull('deleted_at')->whereKey($id)->first();

        return $found === null ? 'not_found' : $this->book->fresh($found->id);
    }

    /** A text field of the form ('' when missing or not a text), at most 2048 characters. */
    private static function text(Request $request, string $name): string
    {
        $value = $request->input($name);

        return is_string($value) ? mb_substr($value, 0, 2048) : '';
    }
}
