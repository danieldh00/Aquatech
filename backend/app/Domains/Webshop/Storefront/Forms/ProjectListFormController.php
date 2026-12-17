<?php

namespace App\Domains\Webshop\Storefront\Forms;

use App\Domains\Audit\AuditLog;
use App\Domains\Webshop\Accounts\AccountLimit;
use App\Domains\Webshop\Buyer;
use App\Domains\Webshop\Orders\OrderRefused;
use App\Domains\Webshop\ProjectLists\ProjectLists;
use App\Domains\Webshop\Storefront\ProfilePageController;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The two forms on one project list in Mijn account (TAK-0044), handled by Laravel instead of the old storefront
 * (Melding: TAK-0176): put the list in the cart (added or replacing it) and delete the list. Same answers as the old
 * storefront routes: a relative 303 with a notice code, the login page without a session, 404 while ordering is off.
 * Only the signed-in business customer's own list counts; the customer comes from the session cookie, never from the form.
 */
final class ProjectListFormController
{
    /** Form posts per account per minute (as the account bucket of the shop API). */
    public const MAX_PER_MINUTE = 120;

    public function __construct(
        private readonly ShopVisitor $visitor,
        private readonly ShopFormPages $pages,
        private readonly ProjectLists $lists,
        private readonly AuditLog $audit,
    ) {}

    /**
     * Puts the available lines of the list in the cart; field `mode` = replace empties the cart first.
     */
    public function cart(Request $request, string $id): Response
    {
        $gate = $this->gate($request);
        if ($gate instanceof Response) {
            return $gate;
        }
        $list = $this->own($gate, $id);
        if ($list === null) {
            return ProfilePageController::relative('../../?melding=fout', 303);
        }
        $wanted = [];
        $unavailable = [];
        foreach (is_array($list['lines'] ?? null) ? $list['lines'] : [] as $line) {
            $code = is_array($line) && is_string($line['code'] ?? null) ? $line['code'] : '';
            $qty = is_array($line) && is_int($line['qty'] ?? null) ? $line['qty'] : 0;
            if ($code === '') {
                continue;
            }
            if (($line['available'] ?? false) !== true) {
                $unavailable[] = $code;
            } elseif ($qty >= 1) {
                $wanted[] = ['code' => mb_strtoupper($code), 'qty' => $qty];
            }
        }
        $base = $request->input('mode') === 'replace' ? [] : ShopCart::read($request);
        $merged = ShopCart::add($base, $wanted);
        $notOrderable = [...$unavailable, ...$merged['skipped']];
        $location = '../../../../winkelwagen/?opnieuw='.(count($wanted) - count($merged['skipped'])).($notOrderable !== [] ? '&niet='.self::uriComponent(implode(',', $notOrderable)) : '');
        $response = ProfilePageController::relative($location, 303);
        $response->headers->set('Set-Cookie', ShopCart::header($request, $merged['lines']), false);

        return $response;
    }

    /**
     * Deletes the list.
     */
    public function delete(Request $request, string $id): Response
    {
        $gate = $this->gate($request);
        if ($gate instanceof Response) {
            return $gate;
        }
        $ok = false;
        if (preg_match(ShopVisitor::ORDER_ID, $id) === 1 && $gate['business']) {
            try {
                $this->lists->delete($gate['customer'], $id);
                $this->audit->record('webshop.project_list_deleted', $gate['user'], ['list' => $id]);
                $ok = true;
            } catch (OrderRefused) {
                $ok = false;
            }
        }

        return ProfilePageController::relative('../../?melding='.($ok ? 'verwijderd' : 'fout'), 303);
    }

    /**
     * The checks every form here shares, in the order of the old storefront: another site, ordering off, not signed in, limit.
     *
     * @return Response|array{user: string, customer: string, business: bool, buyer: Buyer|null}
     */
    private function gate(Request $request): Response|array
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
        if (AccountLimit::exceeded('shop-forms:'.$user->id, self::MAX_PER_MINUTE, 60)) {
            return ProfilePageController::relative('../../?melding=fout', 303);
        }
        $customer = $this->visitor->customer($user);

        return ['user' => $user->id, 'customer' => $customer['id'] ?? '', 'business' => $customer !== null && $customer['buyer']->isBusiness(), 'buyer' => $customer['buyer'] ?? null];
    }

    /**
     * The customer's own list priced now, or null (not business, unknown, someone else's).
     *
     * @param  array{user: string, customer: string, business: bool, buyer: Buyer|null}  $gate
     * @return array<string, mixed>|null
     */
    private function own(array $gate, string $id): ?array
    {
        if (! $gate['business'] || $gate['buyer'] === null || preg_match(ShopVisitor::ORDER_ID, $id) !== 1) {
            return null;
        }
        try {
            return $this->lists->show($gate['customer'], $id, $gate['buyer']);
        } catch (OrderRefused) {
            return null;
        }
    }

    /**
     * A text as JavaScript's encodeURIComponent writes it (the old storefront built these addresses).
     */
    public static function uriComponent(string $text): string
    {
        return strtr(rawurlencode($text), ['%21' => '!', '%2A' => '*', '%27' => "'", '%28' => '(', '%29' => ')']);
    }
}
