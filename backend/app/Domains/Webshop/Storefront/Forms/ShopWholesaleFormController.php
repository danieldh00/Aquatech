<?php

namespace App\Domains\Webshop\Storefront\Forms;

use App\Domains\Webshop\Accounts\ShopProfile;
use App\Domains\Webshop\Buyer;
use App\Domains\Webshop\ShopPricer;
use App\Domains\Webshop\Storefront\Models\JsValue;
use App\Domains\Webshop\Storefront\Models\NativeShopPages;
use App\Domains\Webshop\Storefront\ProfilePageController;
use App\Domains\Webshop\Storefront\Routes\ShopGate;
use App\Domains\Webshop\Storefront\ShopPageRenderer;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The actions of the wholesale window (POST /groothandel/), handled by Laravel instead of the old storefront (Melding:
 * TAK-0184): the quick order list (action bestellen), a pasted list (plakken) and an earlier order again (opnieuw). Step
 * for step as the handler in hub/backend/src/webshop/storefront.js with wholesale.js: the requested lines are rounded up
 * to the pack size and minimum, unknown codes are named, and the cart cookie is written. Everything fine: straight to the
 * cart; otherwise the window again with the outcome (and what of the pasted list was not processed).
 */
final class ShopWholesaleFormController
{
    /** The storefront's body limits of the window (express.urlencoded 256kb, parameterLimit 3000). */
    private const BODY_BYTES = 262144;

    private const MAX_FIELDS = 3000;

    /** Read at most this many lines of a pasted list (MAX_PASTE_LINES in wholesale.js). */
    private const MAX_PASTE_LINES = 300;

    /** A pasted line longer than this is refused (MAX_LINE_LENGTH in wholesale.js). */
    private const MAX_LINE_LENGTH = 200;

    /** Words of a header line of a pasted list ("Artikelcode;Aantal", HEADER_WORDS in wholesale.js). */
    private const HEADER_WORDS = ['artikel', 'artikelnr', 'artikelnummer', 'artikelcode', 'nr', 'nummer', 'no', 'code', 'sku', 'item', 'aantal', 'qty', 'quantity', 'stuks', 'hoeveelheid'];

    public function __construct(private readonly ShopPageRenderer $renderer) {}

    /**
     * POST /groothandel/: one action of the window.
     */
    public function __invoke(Request $request): Response
    {
        $refused = ShopGate::refused($request);
        if ($refused !== null) {
            return $refused;
        }
        $body = $request->getContent();
        if (strlen($body) > self::BODY_BYTES || count(array_filter(explode('&', $body), static fn (string $pair): bool => $pair !== '')) > self::MAX_FIELDS) {
            return response('Payload Too Large', 413, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store']);
        }
        if (in_array($request->headers->get('sec-fetch-site'), ['cross-site', 'same-site'], true)) {
            return ShopFormPages::crossSite();
        }
        $visitor = app(ShopVisitor::class);
        if (! $visitor->orderingOn()) {
            return app(ShopFormPages::class)->notFound($request, '../');
        }
        $user = app(ShopProfile::class)->userOf($request);
        if ($user === null) {
            return ProfilePageController::relative('../inloggen/', 303);
        }
        $customer = $visitor->customer($user);
        $buyer = $customer['buyer'] ?? null;
        if (! $buyer instanceof Buyer || ! $buyer->wholesale) {
            return app(ShopFormPages::class)->notFound($request, '../');
        }
        $fields = ShopFormInput::rawFields($request, self::MAX_FIELDS);
        $wanted = $this->wantedFrom($request, $fields, (string) $user->id);
        if ($wanted === null) {
            return ProfilePageController::relative('./', 303);
        }
        $resolved = $this->resolve($wanted['wanted'], $buyer);
        $merged = ShopCart::add(ShopCart::read($request), $resolved['entries']);
        $problems = [...$wanted['problems'], ...$resolved['problems']];
        $notice = ['added' => count($resolved['entries']) - count($merged['skipped']), 'adjusted' => $resolved['adjusted'], 'problems' => $problems, 'skipped' => $merged['skipped']];
        $cookie = $resolved['entries'] !== [] ? ShopCart::header($request, $merged['lines']) : null;
        if ($notice['added'] > 0 && $problems === [] && $resolved['adjusted'] === [] && $merged['skipped'] === []) {
            $response = ProfilePageController::relative('../winkelwagen/', 303);
        } else {
            $failed = [...array_map(static fn (array $problem): string => $problem['text'], $resolved['problems']), ...$merged['skipped']];
            $pasted = $problems !== [] || $merged['skipped'] !== [] ? self::unprocessed($wanted, $failed) : '';
            $response = $this->window($request, $notice, $pasted, $resolved['entries'] !== [] ? $merged['lines'] : null);
        }
        if ($cookie !== null) {
            $response->headers->set('Set-Cookie', $cookie, false);
        }

        return $response;
    }

    /**
     * The requested articles of a form (wantedFrom in storefront.js), or null for an unknown action.
     *
     * @param  array<string, string|list<string>>  $fields
     * @return array{wanted: list<array{code: string, qty: int}>, problems: list<array{text: string, message: string}>, pasted: string, problemLines?: list<int>, rows?: list<array{line: int, code: string}>, stoppedAt?: int}|null
     */
    private function wantedFrom(Request $request, array $fields, string $userId): ?array
    {
        $action = $fields['action'] ?? null;
        if ($action === 'bestellen') {
            $wanted = [];
            foreach ($fields as $name => $value) {
                $qty = is_string($value) ? self::number($value) : null;
                if (str_starts_with($name, 'q:') && $qty !== null && $qty >= 1) {
                    $wanted[] = ['code' => mb_strtoupper(JsValue::trim(mb_substr($name, 2))), 'qty' => $qty];
                }
            }

            return ['wanted' => $wanted, 'problems' => $wanted !== [] ? [] : [['text' => 'Snelbestellijst', 'message' => 'Vul bij minstens één artikel een aantal in.']], 'pasted' => ''];
        }
        if ($action === 'plakken') {
            $list = $fields['lijst'] ?? '';
            $text = JsValue::slice(is_array($list) ? implode(',', $list) : $list, 20000);
            $parsed = self::parse($text);
            $problems = array_map(static fn (array $problem): array => ['text' => 'Regel '.$problem['line'].' ('.$problem['text'].')', 'message' => $problem['message']], $parsed['problems']);
            if ($parsed['truncated']) {
                $problems[] = ['text' => 'Lijst', 'message' => 'Alleen de eerste '.self::MAX_PASTE_LINES.' regels zijn gelezen; plak de rest apart.'];
            }
            if ($parsed['entries'] === [] && $problems === []) {
                $problems[] = ['text' => 'Lijst', 'message' => 'Er staan geen artikelcodes in de lijst.'];
            }

            return ['wanted' => $parsed['entries'], 'problems' => $problems, 'pasted' => $text, 'problemLines' => array_map(static fn (array $problem): int => $problem['line'], $parsed['problems']), 'rows' => $parsed['rows'], 'stoppedAt' => $parsed['stoppedAt']];
        }
        if ($action === 'opnieuw') {
            $orderId = $fields['orderId'] ?? '';
            $access = is_string($orderId) ? app(ShopVisitor::class)->orderAccess($request, $orderId) : null;
            if ($access === null || $access['guest'] || (string) ($access['user']->id ?? '') !== $userId) {
                return ['wanted' => [], 'problems' => [['text' => 'Bestelling', 'message' => 'Deze bestelling is niet gevonden.']], 'pasted' => ''];
            }
            $wanted = [];
            foreach ($access['order']->lines->sortBy('position') as $line) {
                $wanted[] = ['code' => mb_strtoupper((string) $line->code), 'qty' => (int) $line->qty];
            }

            return ['wanted' => $wanted, 'problems' => [], 'pasted' => ''];
        }

        return null;
    }

    /**
     * The requested lines as cart lines (resolveWanted in storefront.js): unknown codes drop out with a message, quantities
     * are rounded up to the pack size and minimum of the wholesale customer.
     *
     * @param  list<array{code: string, qty: int}>  $wanted
     * @return array{entries: list<array{code: string, qty: int}>, adjusted: list<array{code: string, from: int, to: int, reason: string}>, problems: list<array{text: string, message: string}>}
     */
    private function resolve(array $wanted, Buyer $buyer): array
    {
        $byCode = [];
        if ($wanted !== []) {
            foreach (app(ShopPricer::class)->price(array_map(static fn (array $want): array => ['code' => $want['code'], 'qty' => 1], $wanted), $buyer)['lines'] as $line) {
                $byCode[mb_strtoupper((string) $line['code'])] = $line;
            }
        }
        $entries = [];
        $adjusted = [];
        $problems = [];
        foreach ($wanted as $want) {
            $line = $byCode[$want['code']] ?? null;
            if ($line === null) {
                $problems[] = ['text' => $want['code'], 'message' => 'Onbekende artikelcode, of niet meer te koop.'];

                continue;
            }
            $packSize = max(1, (int) ($line['wholesale']['pack_size'] ?? 1));
            $minimum = (int) (ceil(max(1, (int) ($line['wholesale']['minimum'] ?? 1)) / $packSize) * $packSize);
            $qty = (int) (ceil(max($want['qty'], $minimum) / $packSize) * $packSize);
            if ($qty > ShopCart::MAX_QTY) {
                $problems[] = ['text' => $want['code'], 'message' => 'Het afgeronde aantal ('.$qty.') is hoger dan het maximum van '.ShopCart::MAX_QTY.' stuks per regel.'];

                continue;
            }
            if ($qty !== $want['qty']) {
                $reason = $want['qty'] < $minimum
                    ? ($packSize > 1 ? 'Minimaal '.$minimum.' stuks, en alleen per '.$packSize : 'Minimaal '.$minimum.' stuks')
                    : ($want['qty'] % $packSize !== 0 ? 'Alleen per '.$packSize.' stuks' : '');
                $adjusted[] = ['code' => (string) $line['code'], 'from' => $want['qty'], 'to' => $qty, 'reason' => $reason];
            }
            $entries[] = ['code' => mb_strtoupper((string) $line['code']), 'qty' => $qty];
        }

        return ['entries' => $entries, 'adjusted' => $adjusted, 'problems' => $problems];
    }

    /**
     * Reads a pasted order list (parseOrderList in wholesale.js): per line an article code and a quantity, separated by a
     * tab, semicolon, comma, colon, = or space; a line with only a code counts as 1; a header line and empty lines are
     * skipped; the same code twice is added up.
     *
     * @return array{entries: list<array{code: string, qty: int}>, problems: list<array{line: int, text: string, message: string}>, truncated: bool, rows: list<array{line: int, code: string}>, stoppedAt: int}
     */
    private static function parse(string $text): array
    {
        $lines = explode("\n", str_replace("\r", '', $text));
        $entries = [];
        $positions = [];
        $problems = [];
        $rows = [];
        $read = 0;
        $truncated = false;
        $stoppedAt = count($lines);
        foreach ($lines as $index => $line) {
            $raw = JsValue::trim($line);
            if ($raw === '' || ($index === 0 && self::isHeader($raw))) {
                continue;
            }
            if ($read >= self::MAX_PASTE_LINES) {
                $truncated = true;
                $stoppedAt = $index;

                break;
            }
            $read++;
            if (JsValue::slice($raw, self::MAX_LINE_LENGTH + 1) !== JsValue::slice($raw, self::MAX_LINE_LENGTH)) {
                $problems[] = ['line' => $index + 1, 'text' => JsValue::slice($raw, 40).'…', 'message' => 'De regel is te lang (hoogstens '.self::MAX_LINE_LENGTH.' tekens).'];

                continue;
            }
            $match = preg_match('/^(.*?)[\s;,:=×]+x?\s*(\d{1,6})\s*$/iu', $raw, $parts) === 1;
            $code = mb_strtoupper(JsValue::trim((string) preg_replace('/^["\']|["\']$/u', '', $match ? $parts[1] : $raw)));
            $qty = $match ? (int) $parts[2] : 1;
            if ($code === '' || mb_strlen($code) > 60) {
                $problems[] = ['line' => $index + 1, 'text' => JsValue::slice($raw, 80), 'message' => 'Geen artikelcode gevonden.'];

                continue;
            }
            if ($qty < 1) {
                $problems[] = ['line' => $index + 1, 'text' => JsValue::slice($raw, 80), 'message' => 'Het aantal moet minimaal 1 zijn.'];

                continue;
            }
            $rows[] = ['line' => $index + 1, 'code' => $code];
            if (array_key_exists($code, $positions)) {
                $entry = $entries[$positions[$code]];
                $entries[$positions[$code]] = ['code' => $entry['code'], 'qty' => $entry['qty'] + $qty];
            } else {
                $positions[$code] = count($entries);
                $entries[] = ['code' => $code, 'qty' => $qty];
            }
        }

        return ['entries' => $entries, 'problems' => $problems, 'truncated' => $truncated, 'rows' => $rows, 'stoppedAt' => $stoppedAt];
    }

    /** Whether the first line is a header: only words like article code and quantity, no real code (isHeaderLine). */
    private static function isHeader(string $line): bool
    {
        $words = array_values(array_filter((array) preg_split('/[\s;,:=\t]+/u', JsValue::lower($line)), static fn ($word): bool => $word !== ''));

        return count($words) > 1 && array_all($words, static fn ($word): bool => in_array($word, self::HEADER_WORDS, true));
    }

    /**
     * The lines of a pasted list that were not processed (unreadable, unknown code or no room in the cart), so a corrected
     * list adds no line twice (unprocessedLines in storefront.js).
     *
     * @param  array{pasted: string, problemLines?: list<int>, rows?: list<array{line: int, code: string}>, stoppedAt?: int}  $wanted
     * @param  list<string>  $failedCodes
     */
    private static function unprocessed(array $wanted, array $failedCodes): string
    {
        if (! isset($wanted['problemLines'])) {
            return $wanted['pasted'];
        }
        $unreadable = array_flip($wanted['problemLines']);
        $failedRows = [];
        foreach ($wanted['rows'] ?? [] as $row) {
            if (in_array($row['code'], $failedCodes, true)) {
                $failedRows[$row['line']] = true;
            }
        }
        $kept = [];
        foreach (explode("\n", str_replace("\r", '', $wanted['pasted'])) as $index => $line) {
            if (JsValue::trim($line) !== '' && (isset($unreadable[$index + 1]) || isset($failedRows[$index + 1]) || $index >= ($wanted['stoppedAt'] ?? 0))) {
                $kept[] = $line;
            }
        }

        return implode("\n", $kept);
    }

    /** Math.floor(Number(value)) of a field, null when it is no number. */
    private static function number(string $value): ?int
    {
        $text = JsValue::trim($value);
        if ($text === '') {
            return 0;
        }

        return preg_match('/^[+-]?(\d+\.?\d*|\.\d+)(e[+-]?\d+)?$/i', $text) === 1 ? (int) floor((float) $text) : null;
    }

    /**
     * The window again with the outcome of the action and the pasted text, the header already counting the new cart.
     *
     * @param  array{added: int, adjusted: list<array<string, mixed>>, problems: list<array<string, string>>, skipped: list<string>}  $notice
     * @param  list<array{code: string, qty: int}>|null  $cart  The new cart lines, or null when the cart did not change.
     */
    private function window(Request $request, array $notice, string $pasted, ?array $cart): Response
    {
        $page = $request->duplicate();
        $page->setMethod('GET');
        $page->server->set('QUERY_STRING', '');
        if ($cart !== null) {
            $cookies = array_filter(array_map('trim', explode(';', (string) $request->headers->get('cookie', ''))), static fn (string $pair): bool => $pair !== '' && ! str_starts_with($pair, ShopCart::COOKIE.'='));
            $page->headers->set('cookie', implode('; ', [...$cookies, ShopCart::COOKIE.'='.ShopCart::encode($cart)]));
        }
        $transform = static function (array $model) use ($notice, $pasted): array {
            $content = is_array($model['page'] ?? null) ? $model['page'] : [];
            if (($content['kind'] ?? null) === 'wholesale') {
                $content['notice'] = $notice;
                $content['pasted'] = $pasted;
            }
            $model['page'] = $content;

            return $model;
        };
        $rootPrefix = str_starts_with($request->getPathInfo(), '/test/') ? '../' : '';
        $native = app(NativeShopPages::class);
        $response = $native->handles($page) ? $native->wholesale($page, $rootPrefix, ['notice' => $notice, 'pasted' => $pasted]) : null;
        $response ??= $this->renderer->render($page, 'groothandel/', 'Shop/WholesalePage', $rootPrefix, $rootPrefix !== '', $transform, true, null, '');
        if ($response === null || $response->getStatusCode() !== 200) {
            return response('Deze pagina is even niet beschikbaar. Probeer het over een paar minuten opnieuw.', 503, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex', 'Retry-After' => '60']);
        }
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
