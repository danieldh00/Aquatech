<?php

namespace App\Domains\Webshop\Storefront\Models;

use App\Domains\Klanten\ShopCustomers;
use App\Domains\Webshop\Accounts\AccountData;
use App\Domains\Webshop\Accounts\AccountLinks;
use App\Domains\Webshop\Accounts\ShopProfile;
use App\Domains\Webshop\Http\Accounts\ProjectListController;
use App\Domains\Webshop\Http\Accounts\ShopQuoteController;
use App\Domains\Webshop\Orders\CustomerOrderPage;
use App\Domains\Webshop\Orders\OrderBackorders;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\QuoteRequests\QuoteRequests;
use App\Domains\Webshop\ShopPricer;
use App\Domains\Webshop\Storefront\Forms\ShopAccountApi;
use App\Domains\Webshop\Storefront\Forms\ShopAccountFormController;
use App\Domains\Webshop\Storefront\Forms\ShopCart;
use App\Domains\Webshop\Storefront\Forms\ShopCartFormController;
use App\Domains\Webshop\Storefront\Forms\ShopFormPages;
use App\Domains\Webshop\Storefront\Forms\ShopVisitor;
use App\Domains\Webshop\Storefront\ProfilePageController;
use App\Domains\Webshop\Storefront\ShopPageRenderer;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The logged-in account pages of the shop (Mijn account): drawn from the webshop API, with the order history and back orders.
 */
trait AccountShopPages
{
    /**
     * The account pages (the accountRoute handlers in storefront.js, API mode): log in, register, forgotten and new
     * password, confirm e-mail address, Mijn account, Mijn bestellingen, the project lists, the quotes and the quote
     * request form below the cart. The same redirects, 404 pages and headers as the old storefront.
     *
     * @param  Request  $request  The visitor's request.
     * @param  string  $path  The address below the shop root with a trailing slash (e.g. 'account/offertes/<id>/').
     * @param  string  $rootPrefix  Extra steps up for relative links: '../' on the test address, '' on the real one.
     * @param  (callable(array<mixed>): array<mixed>)|null  $transform  A form handler's changes to the model (a refused form drawn again).
     * @return Response|null The page or a redirect; null when the address is no account page or it could not be drawn.
     */
    public function account(Request $request, string $path, string $rootPrefix, ?callable $transform = null): ?Response
    {
        $started = hrtime(true);
        $visitor = app(ShopVisitor::class);
        $pages = app(ShopFormPages::class);
        $user = $visitor->user($request);
        $opened = (string) (int) floor(microtime(true) * 1000);
        $query = $request->query->all();
        $text = static fn (string $name): string => is_string($query[$name] ?? null) ? $query[$name] : '';
        $segments = explode('/', trim($path, '/'));
        $id = $segments[2] ?? null;
        if ($id !== null && (count($segments) !== 3 || ! in_array($segments[1], ['projectlijsten', 'offertes'], true))) {
            return self::missing($request);
        }
        $page = $id === null ? trim($path, '/') : $segments[0].'/'.$segments[1].'/:id';
        $cache = 'no-store';
        $noReferrer = false;
        switch ($page) {
            case 'inloggen':
            case 'registreren':
                $next = ShopAccountFormController::nextOf($text('volgende'));
                if ($user !== null) {
                    return ProfilePageController::relative(ShopAccountFormController::destination($next, '../account/'), 302);
                }
                $cache = null;
                $model = $page === 'inloggen'
                    ? AccountPageModel::login($this->input($request), $next)
                    : AccountPageModel::register($this->input($request), $next === 'afrekenen' ? $next : '', $opened);
                break;
            case 'wachtwoord-vergeten':
                $model = AccountPageModel::forgot($this->input($request), $opened);
                break;
            case 'planner':
                // The planner link (accountRoute('/planner') in storefront.js): with an account straight into the
                // planner, without ?account straight into drawing; the sign-up form only with ?account.
                if (! app(ShopPageState::class)->plannerOn()) {
                    return $pages->notFound($request, '../');
                }
                if ($user !== null) {
                    return ProfilePageController::relative('../app/beregening/', 302);
                }
                parse_str(ShopPageRenderer::rawQuery($request) ?? '', $raw);
                if (! array_key_exists('account', $raw)) {
                    return ProfilePageController::relative('../app/beregening/?tekenen', 302);
                }
                $model = AccountPageModel::planner($this->input($request), $opened);
                break;
            case 'wachtwoord-herstellen':
                $noReferrer = true;
                $link = self::linkOf($query, ['token', 'email']);
                $model = AccountPageModel::reset($this->input($request), $link, $link !== null && ! app(AccountLinks::class)->resetWorks($request, $link['email'], $link['token']));
                break;
            case 'e-mail-bevestigen':
                $noReferrer = true;
                $model = AccountPageModel::verify($this->input($request), self::linkOf($query, ['id', 'exp', 'sig']));
                break;
            case 'account':
                if ($user === null) {
                    return ProfilePageController::relative('../inloggen/', 302);
                }
                $account = AccountData::of($user, app(ShopCustomers::class));
                $customer = is_array($account['customer']) ? $account['customer'] : null;
                $business = $customer !== null && ($customer['group'] ?? null) === 'zakelijk';
                $ordering = $visitor->orderingOn();
                $profile = $customer === null
                    ? ['customerGroup' => '', 'companyName' => '', 'kvkNumber' => '', 'vatNumber' => '', 'businessRequest' => '']
                    : [
                        'customerGroup' => $business ? 'zakelijk' : '', 'companyName' => JsValue::truthy($customer['company_name'] ?? null) ? JsValue::string($customer['company_name']) : '', 'kvkNumber' => '',
                        'vatNumber' => $business && JsValue::truthy($customer['vat_number'] ?? null) ? JsValue::string($customer['vat_number']) : '',
                        'businessRequest' => JsValue::truthy($customer['business_requested'] ?? null) && ! $business ? 'aangevraagd' : '',
                    ];
                $sent = $text('bevestiging');
                $model = AccountPageModel::account($this->input($request), [
                    'displayName' => JsValue::truthy($account['name']) ? JsValue::string($account['name']) : '', 'username' => JsValue::truthy($account['email']) ? JsValue::string($account['email']) : '',
                    'email' => JsValue::truthy($account['email']) ? JsValue::string($account['email']) : '', 'emailVerified' => (bool) $account['email_verified'], 'isCustomer' => $customer !== null,
                ], [
                    'ordering' => $ordering, 'projectLists' => $ordering && $business, 'shopQuotes' => $ordering && $business, 'profile' => $profile,
                    'requested' => ($query['aangevraagd'] ?? null) === '1', 'verification' => ['available' => true, 'sent' => in_array($sent, ['ja', 'nee', 'limiet'], true) ? $sent : ''],
                ], $opened);
                break;
            case 'bestellingen':
                if (! $visitor->orderingOn()) {
                    return $pages->notFound($request, '../');
                }
                if ($user === null) {
                    return ProfilePageController::relative('../inloggen/', 302);
                }
                $number = floor(JsValue::number($text('pagina')));
                $current = is_nan($number) || $number == 0 ? 1 : max(1, (int) min($number, CustomerOrderPage::MAX_PAGE));
                $customerId = $visitor->customer($user)['id'] ?? null;
                $model = AccountPageModel::orders($this->input($request), self::orderHistory($customerId, $current), $current, self::HISTORY_PAGE, self::backorders($customerId));
                break;
            case 'account/projectlijsten':
            case 'account/projectlijsten/:id':
            case 'account/offertes':
            case 'account/offertes/:id':
            case 'winkelwagen/offerte':
                $depth = str_repeat('../', count($segments));
                if (! $visitor->orderingOn()) {
                    return $pages->notFound($request, $depth);
                }
                if ($user === null) {
                    return ProfilePageController::relative($depth.'inloggen/', 303);
                }
                $answer = $this->accountApi($request, $page, $id);
                if ($answer instanceof Response) {
                    return $answer;
                }
                $notice = $text('melding');
                $model = match ($page) {
                    'account/projectlijsten' => AccountPageModel::projectLists($this->input($request), $answer, $notice),
                    'account/projectlijsten/:id' => AccountPageModel::projectList($this->input($request), $answer, $notice),
                    'account/offertes' => AccountPageModel::quotes($this->input($request), $answer, $notice),
                    'account/offertes/:id' => AccountPageModel::quote($this->input($request), $answer, $notice),
                    default => AccountPageModel::quoteForm($this->input($request), $answer, $text('lijst') !== '' ? ['project_list_id' => $text('lijst')] : [], ''),
                };
                break;
            default:
                return self::missing($request);
        }
        if ($transform !== null) {
            /** @var array<string, mixed> $model */
            $model = $transform($model);
        }
        $response = $this->draw($request, $model, 'Shop/AccountPage', $rootPrefix, $this->input($request)['shop'], $cache, $started);
        if ($response !== null && $noReferrer) {
            $response->headers->set('Referrer-Policy', 'no-referrer');
        }

        return $response;
    }

    /**
     * The fields of a link from the mail (linkOf in storefront.js): each cut to 200 characters, null when all are empty.
     *
     * @param  array<mixed>  $query  The query of the address.
     * @param  list<string>  $names  The field names.
     * @return array<string, string>|null
     */
    private static function linkOf(array $query, array $names): ?array
    {
        $fields = [];
        foreach ($names as $name) {
            $fields[$name] = mb_substr(is_string($query[$name] ?? null) ? $query[$name] : '', 0, 200);
        }

        return implode('', $fields) !== '' ? $fields : null;
    }

    /**
     * The webshop API's answer for a project list or quote page, as the storefront asked it (storefront-project-lists.js,
     * storefront-shop-quotes.js): the list page outcome, the one item, the 404 page or a redirect.
     *
     * @param  string  $page  The page pattern.
     * @param  string|null  $id  The id from the address.
     * @return Response|array<mixed> The outcome for the model, or the answer itself.
     */
    private function accountApi(Request $request, string $page, ?string $id): Response|array
    {
        $session = ShopProfile::tokenOf($request);
        $bucket = ['account', 120, 12000];
        if ($page === 'winkelwagen/offerte') {
            $user = app(ShopVisitor::class)->user($request);
            $buyer = $user === null ? null : ShopCartFormController::businessBuyer($user);
            if ($buyer === null || ! app(QuoteRequests::class)->offered(app(ShopPricer::class)->price(ShopCart::read($request), $buyer), $buyer)) {
                return ProfilePageController::relative('../', 303);
            }
            $out = ShopAccountApi::call($request, ProjectListController::class.'@index', [], $bucket, $session, 'GET');

            /** @var list<array<mixed>> $lists */
            $lists = $out['status'] === 200 && is_array($out['data']['data'] ?? null) ? array_values($out['data']['data']) : [];

            return $lists;
        }
        $quotes = str_starts_with($page, 'account/offertes');
        $controller = $quotes ? ShopQuoteController::class : ProjectListController::class;
        if ($id === null) {
            $out = ShopAccountApi::call($request, $controller.'@index', [], $bucket, $session, 'GET');
            $key = $quotes ? 'quotes' : 'lists';

            return $out['status'] === 200 && is_array($out['data']['data'] ?? null) ? [$key => $out['data']['data']] : ['error' => $out['status'] === 403 ? 'business_only' : 'failed'];
        }
        $out = preg_match(ShopVisitor::ORDER_ID, $id) === 1
            ? ShopAccountApi::call($request, $controller.'@show', [], $bucket, $session, 'GET', [$quotes ? 'quote' : 'list' => $id])
            : ['status' => 404, 'data' => []];
        $item = $out['data'][$quotes ? 'quote' : 'list'] ?? null;
        if ($out['status'] === 200 && is_array($item)) {
            return $item;
        }
        if ($out['status'] === 404) {
            return app(ShopFormPages::class)->notFound($request, '../../../');
        }

        return ProfilePageController::relative('../?melding=fout', 303);
    }

    /**
     * One page of the customer's order history as the API summarises it (listForUser in api-web-orders.js).
     *
     * @return array{items: list<array{id: string, number: string, createdAt: string|null, status: string, total: int|float}>, total: int}
     */
    private static function orderHistory(?string $customerId, int $page): array
    {
        if ($customerId === null) {
            return ['items' => [], 'total' => 0];
        }
        $answer = CustomerOrderPage::respond($customerId, Request::create('/', 'GET', ['page' => $page, 'per_page' => self::HISTORY_PAGE]));
        $body = json_decode((string) $answer->getContent(), true);
        $body = is_array($body) ? $body : [];
        $meta = is_array($body['meta'] ?? null) ? $body['meta'] : [];
        $items = [];
        foreach (is_array($body['data'] ?? null) ? $body['data'] : [] as $order) {
            if (is_array($order)) {
                $cents = is_int($order['total_incl_cents'] ?? null) ? $order['total_incl_cents'] : 0;
                $items[] = [
                    'id' => JsValue::string($order['id'] ?? null), 'number' => JsValue::string($order['number'] ?? null), 'createdAt' => is_string($order['created_at'] ?? null) ? $order['created_at'] : null,
                    'status' => JsValue::string($order['status'] ?? null), 'total' => $cents % 100 === 0 ? intdiv($cents, 100) : $cents / 100,
                ];
            }
        }
        $total = is_int($meta['total'] ?? null) && $meta['total'] > 0 ? $meta['total'] : count($items);

        return ['items' => $items, 'total' => $total];
    }

    /**
     * The customer's open backorder lines (backordersForUser in api-web-orders.js).
     *
     * @return list<array{orderId: mixed, orderNumber: mixed, name: mixed, code: mixed, unit: string, backorder: int|float, expectedOn: string|null}>
     */
    private static function backorders(?string $customerId): array
    {
        if ($customerId === null) {
            return [];
        }
        /** @var list<array<string, mixed>> $rows */
        $rows = json_decode((string) json_encode(app(OrderBackorders::class)->openLinesOf($customerId)), true) ?: [];

        return array_map(static fn (array $row): array => [
            'orderId' => $row['order_id'] ?? null, 'orderNumber' => $row['order_number'] ?? null, 'name' => JsValue::truthy($row['name'] ?? null) ? JsValue::string($row['name']) : '',
            'code' => JsValue::truthy($row['code'] ?? null) ? JsValue::string($row['code']) : '', 'unit' => JsValue::truthy($row['unit'] ?? null) ? JsValue::string($row['unit']) : '',
            'backorder' => is_int($row['backorder'] ?? null) || is_float($row['backorder'] ?? null) ? $row['backorder'] : 0, 'expectedOn' => is_string($row['expected_on'] ?? null) && $row['expected_on'] !== '' ? $row['expected_on'] : null,
        ], $rows);
    }

    /**
     * The customer's last five orders without the cancelled ones (orders.listForUser with limit 5 in the storefront).
     *
     * @param  string  $customerId  The customer.
     * @return list<array{id: string, number: string, createdAt: string|null, total: int|float}>
     */
    private static function recentOrders(string $customerId): array
    {
        $orders = WebOrder::query()->where('customer_id', $customerId)->where('status', '!=', 'geannuleerd')
            ->select(['id', 'number', 'total_incl_cents', 'created_at'])
            ->orderByDesc('created_at')->orderByDesc('number')->limit(5)->get();
        $recent = [];
        foreach ($orders as $order) {
            $cents = (int) $order->total_incl_cents;
            $recent[] = ['id' => (string) $order->id, 'number' => (string) $order->number, 'createdAt' => $order->created_at?->toIso8601String(), 'total' => $cents % 100 === 0 ? intdiv($cents, 100) : $cents / 100];
        }

        return $recent;
    }
}
