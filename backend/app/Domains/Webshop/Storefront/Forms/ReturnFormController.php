<?php

namespace App\Domains\Webshop\Storefront\Forms;

use App\Domains\Webshop\Accounts\AccountLimit;
use App\Domains\Webshop\Http\Returns\RequestReturnRequest;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\Returns\ReturnRefused;
use App\Domains\Webshop\Returns\Returns;
use App\Domains\Webshop\Returns\WebReturn;
use App\Domains\Webshop\Storefront\Models\NativeShopPages;
use App\Domains\Webshop\Storefront\ProfilePageController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * The return forms on an order in the shop, handled by Laravel instead of the old storefront (Melding: TAK-0181): ask a
 * return (POST /bestelling/{id}/retour) and withdraw one that is still asked (POST /bestelling/{id}/retour/{rid}/intrekken).
 * Same checks, texts, statuses and redirects as the storefront handlers with the webshop API (storefront.js +
 * api-returns.js): the signed-in customer's own order or a guest order whose token this browser remembers; a refusal
 * shows the order page again with the message and the filled-in values.
 */
final class ReturnFormController
{
    /** Return requests per visitor per hour (returnLimiter in the storefront). */
    public const MAX_PER_HOUR = 20;

    /** The storefront's own texts for the API's refusal codes (REFUSALS in api-returns.js). */
    private const REFUSALS = [
        'not_shipped' => 'Een retour kan pas als de bestelling is verzonden.',
        'no_lines' => 'Kies minstens één artikel om terug te sturen.',
        'wrong_status' => 'Deze retour kan niet meer worden ingetrokken.',
        'return_not_found' => 'Retour niet gevonden.',
        'order_not_found' => 'Bestelling niet gevonden.',
    ];

    /**
     * The services are resolved per request (app()): the router keeps controller instances, so services that read
     * settings must not be kept in the constructor.
     */
    public function __construct(private readonly ShopFormPages $pages) {}

    /**
     * Asks a return: lines from the fields qty:<code>, a reason and an optional note.
     *
     * @param  Request  $request  The visitor's form.
     * @param  string  $id  The order id from the address.
     * @return Response A redirect to the order page, or the order page again with the refusal.
     */
    public function request(Request $request, string $id): Response
    {
        $visitor = app(ShopVisitor::class);
        if (ProfilePageController::crossSite($request)) {
            return ShopFormPages::crossSite();
        }
        if (! $visitor->orderingOn()) {
            return $this->pages->notFound($request, '../');
        }
        $access = $visitor->orderAccess($request, $id);
        if ($access === null) {
            return $visitor->user($request) !== null ? $this->pages->notFound($request, '../../') : ProfilePageController::relative('../../inloggen/', 303);
        }
        // A business order has no returns in the shop, so there is no page to show the refusal on (Melding: TAK-0370).
        if (! Returns::selfService($access['order'])) {
            return self::businessOrder();
        }
        if (AccountLimit::exceeded('shop-return:'.ShopFormInput::clientKey((string) $request->ip()), self::MAX_PER_HOUR, 3600)) {
            return response('Te veel aanvragen vanaf dit adres. Probeer het later opnieuw.', 429, ['Content-Type' => 'text/plain; charset=utf-8']);
        }
        $fields = ShopFormInput::rawFields($request);
        $refusal = $this->ask(app(Returns::class), $access['order'], $fields);
        if ($refusal !== null) {
            return $this->orderPageAgain($request, $id, $fields, $refusal['message'], $refusal['status']);
        }
        $response = ProfilePageController::relative('./', 303);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    /**
     * Withdraws a return of this order that is still asked.
     *
     * @param  Request  $request  The visitor's form.
     * @param  string  $id  The order id from the address.
     * @param  string  $returnId  The return id from the address.
     * @return Response A redirect to the order page, the not-found page, or the refusal as text.
     */
    public function withdraw(Request $request, string $id, string $returnId): Response
    {
        $visitor = app(ShopVisitor::class);
        $limited = ShopFormPages::visitorLimited($request, 'return-withdraw');
        if ($limited !== null) {
            return $limited;
        }
        if (ProfilePageController::crossSite($request)) {
            return ShopFormPages::crossSite();
        }
        if (! $visitor->orderingOn()) {
            return $this->pages->notFound($request, '../');
        }
        $access = $visitor->orderAccess($request, $id);
        if ($access === null) {
            return $visitor->user($request) !== null ? $this->pages->notFound($request, '../../../../') : ProfilePageController::relative('../../../../inloggen/', 303);
        }
        if (! Returns::selfService($access['order'])) {
            return self::businessOrder();
        }
        // The return must belong to this order (the one the visitor has access to); a guest-asked return of an order that
        // was linked to an account later is withdrawn by its owner through the order (as returns.get in the storefront).
        $found = preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $returnId) === 1
            && WebReturn::query()->whereKey($returnId)->where('web_order_id', $access['order']->id)->exists();
        if (! $found) {
            return $this->pages->notFound($request, '../../../../');
        }
        try {
            app(Returns::class)->withdraw($access['order'], $returnId);
        } catch (ReturnRefused $refused) {
            return response(self::REFUSALS[$refused->reason] ?? $refused->getMessage(), self::status($refused->status), ['Content-Type' => 'text/plain; charset=utf-8']);
        }

        return ProfilePageController::relative('../../', 303);
    }

    /**
     * Asks the return as the storefront did through the API: what can go back is checked first (with the storefront's
     * texts), then the lines go per order line to the returns, which check everything again in one transaction.
     *
     * @param  Returns  $returns  The returns.
     * @param  WebOrder  $order  The order the visitor has access to.
     * @param  array<string, string|list<string>>  $fields  The form fields.
     * @return array{message: string, status: int}|null The refusal, or null when the return was asked.
     */
    private function ask(Returns $returns, WebOrder $order, array $fields): ?array
    {
        $eligible = $returns->eligibility($order);
        if (! $eligible['shipped']) {
            return ['message' => self::REFUSALS['not_shipped'], 'status' => 409];
        }
        if (! $eligible['open']) {
            return ['message' => (new ReturnRefused(409, 'period_over', ['days' => $eligible['days']]))->getMessage(), 'status' => 409];
        }
        $reason = is_string($fields['reason'] ?? null) ? $fields['reason'] : '';
        if (! in_array($reason, WebReturn::REASONS, true)) {
            return ['message' => 'Kies een reden voor de retour.', 'status' => 400];
        }
        $wanted = [];
        foreach ($fields as $name => $value) {
            if (! str_starts_with($name, 'qty:')) {
                continue;
            }
            $qty = self::quantity($value);
            if ($qty > 0) {
                $code = substr($name, 4);
                $wanted[$code] = ($wanted[$code] ?? 0) + $qty;
            }
        }
        if ($wanted === []) {
            return ['message' => self::REFUSALS['no_lines'], 'status' => 400];
        }
        $lines = [];
        foreach ($wanted as $code => $qty) {
            // A code on more lines: the pieces go over those lines, in order.
            $available = array_values(array_filter($eligible['lines'], static fn (array $line): bool => $line['code'] === (string) $code));
            $total = array_sum(array_column($available, 'returnable'));
            if ($available === []) {
                return ['message' => "Artikel {$code} kan niet (meer) terug.", 'status' => 409];
            }
            if ($qty > $total) {
                return ['message' => "Van {$available[0]['name']} kunnen nog {$total} terug.", 'status' => 409];
            }
            $left = $qty;
            foreach ($available as $line) {
                $part = min($left, $line['returnable']);
                if ($part > 0) {
                    $lines[] = ['line_id' => $line['line_id'], 'qty' => $part];
                }
                $left -= $part;
            }
        }
        $note = is_string($fields['note'] ?? null) ? $fields['note'] : '';
        $note = mb_substr(trim((string) preg_replace('/[\x00-\x1f\x7f]+/', ' ', $note)), 0, 1000);
        // The same validation as the API's form request, with its message on a refusal.
        $validator = Validator::make(['lines' => $lines, 'reason' => $reason, 'note' => $note === '' ? null : $note], (new RequestReturnRequest)->rules());
        if ($validator->fails()) {
            return ['message' => (new ValidationException($validator))->getMessage(), 'status' => 422];
        }
        $perLine = [];
        foreach ($lines as $line) {
            $perLine[strtolower($line['line_id'])] = $line['qty'];
        }
        try {
            $returns->request($order, $perLine, $reason, $note);
        } catch (ReturnRefused $refused) {
            return ['message' => self::REFUSALS[$refused->reason] ?? $refused->getMessage(), 'status' => self::status($refused->status)];
        }

        return null;
    }

    /**
     * The order page again with the refusal and the filled-in values in the block Retourneren (returnsOf in
     * storefront-vue-order-model.js); the rest of the page as the storefront draws it now.
     *
     * @param  Request  $request  The visitor's form.
     * @param  string  $id  The order id.
     * @param  array<string, string|list<string>>  $fields  The form fields.
     * @param  string  $error  The refusal.
     * @param  int  $status  The status of the answer.
     * @return Response The page, or a short error page when it could not be drawn.
     */
    private function orderPageAgain(Request $request, string $id, array $fields, string $error, int $status): Response
    {
        $transform = static function (array $model) use ($fields, $error): array {
            $page = is_array($model['page'] ?? null) ? $model['page'] : [];
            $page['returns'] = self::returnsWith(is_array($page['returns'] ?? null) ? $page['returns'] : null, $fields, $error);
            $model['page'] = $page;

            return $model;
        };
        // The page is read with GET: the form never goes to the storefront.
        $page = $request->duplicate();
        $page->setMethod('GET');
        $response = app(NativeShopPages::class)->order($page, $id, '', $transform);
        if ($response === null || $response->getStatusCode() !== 200) {
            return response('Deze pagina is even niet beschikbaar. Probeer het over een paar minuten opnieuw.', 503, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex', 'Retry-After' => '60']);
        }
        $response->setStatusCode($status);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    /**
     * The block Retourneren with the refusal and the filled-in values. Without a block (nothing returned yet and nothing
     * shipped) only the message shows.
     *
     * @param  array<mixed>|null  $returns  The block as the storefront drew it, or null.
     * @param  array<string, string|list<string>>  $fields  The form fields.
     * @param  string  $error  The refusal.
     * @return array<mixed> The block.
     */
    public static function returnsWith(?array $returns, array $fields, string $error): array
    {
        if ($returns === null) {
            return ['error' => $error, 'earlier' => [], 'form' => null, 'closedNote' => ''];
        }
        $returns['error'] = $error;
        $form = is_array($returns['form'] ?? null) ? $returns['form'] : null;
        if ($form !== null) {
            $form['lines'] = array_map(static function (mixed $line) use ($fields): mixed {
                if (! is_array($line)) {
                    return $line;
                }
                $line['value'] = self::text($fields['qty:'.(is_string($line['code'] ?? null) ? $line['code'] : '')] ?? null);

                return $line;
            }, is_array($form['lines'] ?? null) ? $form['lines'] : []);
            $form['reasons'] = array_map(static function (mixed $reason) use ($fields): mixed {
                if (! is_array($reason)) {
                    return $reason;
                }
                $reason['selected'] = ($reason['key'] ?? null) === ($fields['reason'] ?? null);

                return $reason;
            }, is_array($form['reasons'] ?? null) ? $form['reasons'] : []);
            $form['note'] = self::text($fields['note'] ?? null);
            $returns['form'] = $form;
        }

        return $returns;
    }

    /**
     * A filled-in value as text (textOf in the view model; a field sent twice reads as Node joins a list).
     *
     * @param  string|list<string>|null  $value  The field.
     */
    private static function text(string|array|null $value): string
    {
        return is_array($value) ? implode(',', $value) : (string) $value;
    }

    /**
     * Pieces from a field as Math.floor(Number(value)) in the storefront; anything that is no number counts as none.
     *
     * @param  string|list<string>  $value  The field.
     */
    private static function quantity(string|array $value): int
    {
        if (is_array($value)) {
            return 0;
        }
        $value = trim($value);
        if ($value === '') {
            return 0;
        }
        if (! is_numeric($value)) {
            return 0;
        }
        $number = floor((float) $value);

        return $number > 0 && $number <= PHP_INT_MAX ? (int) $number : 0;
    }

    private static function businessOrder(): Response
    {
        return response((new ReturnRefused(403, 'business_order'))->getMessage(), 403, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store']);
    }

    /** A refusal status as the storefront passes it on (4xx or 5xx, otherwise 400). */
    private static function status(int $status): int
    {
        return $status >= 400 && $status < 600 ? $status : 400;
    }
}
