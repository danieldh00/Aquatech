<?php

namespace App\Domains\Webshop\Storefront\Forms;

use App\Domains\Webshop\Accounts\AccountLimit;
use App\Domains\Webshop\Buyer;
use App\Domains\Webshop\Orders\CustomerOrderChanges;
use App\Domains\Webshop\Orders\OrderRefused;
use App\Domains\Webshop\Orders\OrderSlips;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\ShopPricer;
use App\Domains\Webshop\Storefront\ProfilePageController;
use App\Models\User;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Two forms on an order in the shop, handled by Laravel instead of the old storefront (Melding: TAK-0176): order again
 * (the articles still for sale go into the cart, priced again) and change an open order (TAK-0041: quantities, remove a
 * line, add an article; the order editor decides what is allowed). Access as the old storefront: the signed-in customer's
 * own order or a guest order whose token this browser remembers; anything else gets the neutral "no access" page.
 */
final class OrderFormController
{
    /** Reorders per visitor per minute. */
    public const MAX_AGAIN_PER_MINUTE = 30;

    /** Order changes per account per minute (as the order-changes bucket of the shop API). */
    public const MAX_CHANGES_PER_MINUTE = 20;

    /** At most this many changes in one form (as the shop API validates). */
    private const MAX_CHANGES = 50;

    public function __construct(
        private readonly ShopVisitor $visitor,
        private readonly ShopFormPages $pages,
        private readonly ShopPricer $pricer,
        private readonly CustomerOrderChanges $changes,
    ) {}

    /**
     * Order again (POST /bestelling/{id}/opnieuw/): the lines that still exist go into the cart, the rest is reported.
     */
    public function again(Request $request, string $id): Response
    {
        if (ProfilePageController::crossSite($request)) {
            return ShopFormPages::crossSite();
        }
        if (! $this->visitor->orderingOn()) {
            return $this->pages->notFound($request, '../../../');
        }
        $access = $this->visitor->orderAccess($request, $id);
        if ($access === null) {
            return $this->pages->noOrderAccess($request, '../../../');
        }
        if (AccountLimit::exceeded('shop-reorder:'.($access['user']->id ?? hash('sha256', 'ip:'.$request->ip())), self::MAX_AGAIN_PER_MINUTE, 60)) {
            return ProfilePageController::relative('../../../winkelwagen/?opnieuw=0', 303);
        }
        $wanted = [];
        foreach ($access['order']->lines->sortBy('position') as $line) {
            $wanted[] = ['code' => mb_strtoupper((string) $line->code), 'qty' => (int) $line->qty];
        }
        $buyer = $access['customer']['buyer'] ?? Buyer::guest();
        $priced = $wanted === [] ? ['lines' => [], 'missing' => []] : $this->pricer->price($wanted, $buyer);
        $missing = array_map(static fn ($code): string => (string) $code, [...$priced['missing'], ...$this->pricer->undeliverable($priced['lines'])]);
        $missingUpper = array_map('mb_strtoupper', $missing);
        $known = array_values(array_filter($wanted, static fn (array $line): bool => ! in_array($line['code'], $missingUpper, true) && $line['qty'] >= 1));
        $merged = ShopCart::add(ShopCart::read($request), $known);
        $notOrderable = [...$missing, ...$merged['skipped']];
        $location = '../../../winkelwagen/?opnieuw='.(count($known) - count($merged['skipped'])).($notOrderable !== [] ? '&niet='.ProjectListFormController::uriComponent(implode(',', $notOrderable)) : '');
        $response = ProfilePageController::relative($location, 303);
        $response->headers->set('Set-Cookie', ShopCart::header($request, $merged['lines']), false);

        return $response;
    }

    /**
     * Change an open order (POST /bestelling/{id}/wijzigen/): fields qty:<line id>, addCode and addQty. Only the signed-in
     * customer's own order; the outcome goes back as a fixed code in the address.
     */
    public function change(Request $request, string $id): Response
    {
        if (ProfilePageController::crossSite($request)) {
            return ShopFormPages::crossSite();
        }
        if (! $this->visitor->orderingOn()) {
            return $this->pages->notFound($request, '../../../');
        }
        $access = $this->visitor->orderAccess($request, $id);
        if ($access === null || $access['guest'] || $access['user'] === null) {
            return $this->pages->noOrderAccess($request, '../../../');
        }
        $ops = [];
        foreach ($access['order']->lines->sortBy('position') as $line) {
            $wanted = $request->input('qty:'.$line->id);
            if ($wanted === null || $wanted === '') {
                continue;
            }
            $qty = is_scalar($wanted) && is_numeric($wanted) ? floor((float) $wanted) : NAN;
            if (is_nan($qty) || $qty < 0 || $qty > 99999) {
                return ProfilePageController::relative('../?wijziging=invalid_quantity#wijzigen', 303);
            }
            if ((int) $qty === 0) {
                $ops[] = ['op' => 'remove', 'line_id' => (string) $line->id];
            } elseif ((int) $qty !== (int) $line->qty) {
                $ops[] = ['op' => 'qty', 'line_id' => (string) $line->id, 'qty' => (int) $qty];
            }
        }
        $addCode = mb_substr(trim(is_string($request->input('addCode')) ? $request->input('addCode') : ''), 0, 60);
        if ($addCode !== '') {
            $addQty = $request->input('addQty');
            $addQty = is_scalar($addQty) && is_numeric($addQty) ? floor((float) $addQty) : NAN;
            if (is_nan($addQty) || $addQty < 1 || $addQty > 99999) {
                return ProfilePageController::relative('../?wijziging=invalid_quantity#wijzigen', 303);
            }
            $ops[] = ['op' => 'add', 'code' => $addCode, 'qty' => (int) $addQty];
        }
        if ($ops === []) {
            return ProfilePageController::relative('../#wijzigen', 303);
        }

        return ProfilePageController::relative('../?wijziging='.ProjectListFormController::uriComponent($this->apply($access, $ops)).'#wijzigen', 303);
    }

    /**
     * GET /bestelling/<id>/pakbon.pdf: the packing slip the customer uploaded with a dropshipping order, shown inline.
     * Only for the logged-in owner of the order (no guest), like the old storefront; otherwise login or a plain 404.
     *
     * @param  Request  $request  The request with the shop session cookie.
     * @param  string  $id  Order id from the address.
     * @param  OrderSlips  $slips  The stored packing slips.
     * @return Response The PDF, a redirect to the login or "Geen pakbon gevonden.".
     */
    public function slip(Request $request, string $id, OrderSlips $slips): Response
    {
        if (! $this->visitor->orderingOn()) {
            return $this->pages->notFound($request, '../../');
        }
        if ($this->visitor->user($request) === null) {
            $login = ProfilePageController::relative('../../inloggen/', 302);
            $login->headers->set('Cache-Control', 'private, no-store');

            return $login;
        }
        $access = $this->visitor->orderAccess($request, $id);
        $order = $access === null || $access['guest'] ? null : $access['order'];
        $slip = $order !== null && $order->dropshipping ? $slips->read($order->id) : null;
        if ($slip === null) {
            return response('Geen pakbon gevonden.', 404, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'private, no-store']);
        }

        return response($slip['bytes'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.preg_replace('/[^A-Za-z0-9._ -]/', '_', $slip['name']).'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }

    /**
     * Applies the changes and says how it went: ok, or the code of the refusal.
     *
     * @param  array{order: WebOrder, user: ?User}  $access
     * @param  list<array{op: string, line_id?: string, code?: string, qty?: int, unit_excl_cents?: int|null}>  $ops
     */
    private function apply(array $access, array $ops): string
    {
        $user = $access['user'];
        if ($user === null) {
            return 'order_not_found';
        }
        if (count($ops) > self::MAX_CHANGES) {
            return 'change_failed';
        }
        if (AccountLimit::exceeded('shop-order-changes:'.$user->id, self::MAX_CHANGES_PER_MINUTE, 60)) {
            return 'rate_limited';
        }
        try {
            $this->changes->apply($access['order'], $user, $ops);
        } catch (OrderRefused $refused) {
            return $refused->reason;
        }

        return 'ok';
    }
}
