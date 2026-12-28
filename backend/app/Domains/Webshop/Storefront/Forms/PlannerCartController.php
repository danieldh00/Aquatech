<?php

namespace App\Domains\Webshop\Storefront\Forms;

use App\Domains\Webshop\Buyer;
use App\Domains\Webshop\ShopPricer;
use App\Domains\Webshop\Storefront\ProfilePageController;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * "Alles in winkelwagen" from the planner's bill of materials (POST /winkelwagen/planner/, fields q:<code> with the planned
 * quantity and u:<code> with the planner's unit), handled by Laravel instead of the old storefront (Melding: TAK-0181), as
 * its handler and storefront-cart.js (plannedLinesFrom, convertPlannedQty, setCartLines): every planned article is priced
 * for this visitor; the plan quantity REPLACES the quantity in the cart (clicking twice doubles nothing); a unit that does
 * not match the article's leaves the line out; a wholesale customer gets pack size and minimum rounded up. What is unknown,
 * above 9999 or does not fit goes back in the address (niet=, eenheid=) for the cart page to report.
 */
final class PlannerCartController
{
    /** At most this many bytes of form, as express.urlencoded({ limit: '32kb' }). */
    private const MAX_BODY_BYTES = 32 * 1024;

    /** At most this many fields are read, as express.urlencoded({ parameterLimit: 200 }). */
    private const MAX_FIELDS = 200;

    /** A planned code is cut to this length (CART_CODE_MAX in storefront-cart.js). */
    private const CODE_MAX = 81;

    /** Codes longer than this are not article codes the price API takes (PriceCartRequest). */
    private const PRICEABLE_CODE_MAX = 60;

    /** Other spellings of the same unit (UNIT_ALIASES in storefront-cart.js). */
    private const UNIT_ALIASES = ['stuk' => 'st', 'stuks' => 'st', 'stk' => 'st', 'meter' => 'm', 'mtr' => 'm', 'rollen' => 'rol'];

    public function __construct(
        private readonly ShopVisitor $visitor,
        private readonly ShopFormPages $pages,
        private readonly ShopPricer $pricer,
    ) {}

    /**
     * Puts the planned material in the cart and sends the visitor to the cart page.
     *
     * @param  Request  $request  The planner's form.
     * @return Response The redirect to the cart, or a refusal.
     */
    public function __invoke(Request $request): Response
    {
        $limited = ShopFormPages::visitorLimited($request, 'planner-cart');
        if ($limited !== null) {
            return $limited;
        }
        if (ProfilePageController::crossSite($request)) {
            return ShopFormPages::crossSite();
        }
        if (! $this->visitor->orderingOn()) {
            return $this->pages->notFound($request, '../');
        }
        $body = $request->getContent();
        if (strlen($body) > self::MAX_BODY_BYTES) {
            return response('Payload Too Large', 413, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store']);
        }
        $wanted = self::plannedLines(ShopFormInput::rawFields($request, self::MAX_FIELDS));
        if ($wanted === []) {
            return ProfilePageController::relative('../', 303);
        }
        $user = $this->visitor->user($request);
        $customer = $user === null ? null : $this->visitor->customer($user);
        $buyer = $customer['buyer'] ?? Buyer::guest();
        $priceable = array_values(array_filter($wanted, static fn (array $line): bool => mb_strlen($line['code']) <= self::PRICEABLE_CODE_MAX));
        $tooLong = array_values(array_map(static fn (array $line): string => $line['code'], array_filter($wanted, static fn (array $line): bool => mb_strlen($line['code']) > self::PRICEABLE_CODE_MAX)));
        $priced = $priceable === [] ? ['lines' => [], 'missing' => []] : $this->pricer->price(array_map(static fn (array $line): array => ['code' => $line['code'], 'qty' => $line['qty']], $priceable), $buyer);
        $planned = [];
        foreach ($wanted as $line) {
            $planned[$line['code']] = $line;
        }
        $known = [];
        $tooMany = [];
        $otherUnit = [];
        $gone = $this->pricer->undeliverable($priced['lines']);
        foreach ($priced['lines'] as $line) {
            $code = mb_strtoupper((string) $line['code']);
            if (in_array($line['code'], $gone, true)) {
                continue;
            }
            $plan = $planned[$code] ?? null;
            $qty = $plan === null ? null : self::convertedQty($plan, (string) $line['unit']);
            if ($qty === null) {
                $otherUnit[] = $code;

                continue;
            }
            if ($buyer->wholesale && $line['wholesale'] !== null) {
                $qty = self::roundUp($qty, $line['wholesale']['pack_size'], $line['wholesale']['minimum']);
            }
            if ($qty > ShopCart::MAX_QTY) {
                $tooMany[] = $code;
            } else {
                $known[] = ['code' => $code, 'qty' => $qty];
            }
        }
        $merged = self::setLines(ShopCart::read($request), $known);
        $notOrderable = [...array_map(static fn ($code): string => (string) $code, [...$priced['missing'], ...$gone]), ...$tooLong, ...$tooMany, ...$merged['skipped']];
        $location = '../?plan='.(count($known) - count($merged['skipped']))
            .($notOrderable !== [] ? '&niet='.ProjectListFormController::uriComponent(implode(',', $notOrderable)) : '')
            .($otherUnit !== [] ? '&eenheid='.ProjectListFormController::uriComponent(implode(',', $otherUnit)) : '');
        $response = ProfilePageController::relative($location, 303);
        $response->headers->set('Set-Cookie', ShopCart::header($request, $merged['lines']), false);

        return $response;
    }

    /**
     * The planned lines (plannedLinesFrom): code upper-case and cut, quantity rounded up and at most 9999, each code once,
     * at most 60 lines.
     *
     * @param  array<string, string|list<string>>  $fields
     * @return list<array{code: string, qty: int, planQty: float, unit: string}>
     */
    private static function plannedLines(array $fields): array
    {
        $lines = [];
        $seen = [];
        foreach ($fields as $key => $value) {
            if (! str_starts_with($key, 'q:')) {
                continue;
            }
            $raw = substr($key, 2);
            $code = mb_substr(mb_strtoupper(trim($raw)), 0, self::CODE_MAX);
            // Number() of a repeated field is NaN, of an empty one 0: both leave the line out.
            $text = is_string($value) ? trim($value) : '';
            $planQty = $text !== '' && is_numeric($text) ? (float) $text : NAN;
            $qty = is_nan($planQty) ? 0 : (int) ceil($planQty);
            $unitField = $fields['u:'.$raw] ?? '';
            $unit = mb_substr(trim(is_array($unitField) ? implode(',', $unitField) : $unitField), 0, 12);
            if ($code !== '' && $qty >= 1 && ! isset($seen[$code])) {
                $seen[$code] = true;
                $lines[] = ['code' => $code, 'qty' => min(ShopCart::MAX_QTY, $qty), 'planQty' => min((float) ShopCart::MAX_QTY, $planQty), 'unit' => $unit];
            }
            if (count($lines) >= ShopCart::MAX_LINES) {
                break;
            }
        }

        return $lines;
    }

    /**
     * The planned quantity in the article's unit (convertPlannedQty): the same unit keeps it; another unit cannot be
     * converted, because the shop knows no content per unit.
     *
     * @param  array{qty: int, unit: string}  $plan
     */
    private static function convertedQty(array $plan, string $articleUnit): ?int
    {
        return $plan['unit'] === '' || self::unitKey($plan['unit']) === self::unitKey($articleUnit) ? $plan['qty'] : null;
    }

    /**
     * A unit made comparable: lower case, without spaces and dots, fixed abbreviations.
     */
    private static function unitKey(string $unit): string
    {
        $text = (string) preg_replace('/[\s.]/u', '', mb_strtolower($unit));

        return self::UNIT_ALIASES[$text] ?? $text;
    }

    /**
     * A quantity rounded up to what a wholesale customer can order (roundUpQty in wholesale.js).
     */
    private static function roundUp(int $qty, int $packSize, int $minimum): int
    {
        $pack = max(1, $packSize);
        $least = (int) (ceil(max(1, $minimum) / $pack) * $pack);

        return (int) (ceil(max($qty, $least) / $pack) * $pack);
    }

    /**
     * Puts the planned quantities in the cart (setCartLines): an existing line gets the plan quantity, a new one goes last;
     * what does not fit (too many lines or a too large cookie) is skipped.
     *
     * @param  list<array{code: string, qty: int}>  $current
     * @param  list<array{code: string, qty: int}>  $planned
     * @return array{lines: list<array{code: string, qty: int}>, skipped: list<string>}
     */
    private static function setLines(array $current, array $planned): array
    {
        $next = $current;
        $skipped = [];
        foreach ($planned as $entry) {
            $qty = min(ShopCart::MAX_QTY, max(1, $entry['qty']));
            $candidate = $next;
            $found = false;
            foreach ($candidate as $position => $line) {
                if ($line['code'] === $entry['code']) {
                    $candidate[$position] = ['code' => $line['code'], 'qty' => $qty];
                    $found = true;
                    break;
                }
            }
            if (! $found) {
                $candidate[] = ['code' => $entry['code'], 'qty' => $qty];
            }
            if (count($candidate) > ShopCart::MAX_LINES || strlen(ShopCart::encode($candidate)) > ShopCart::MAX_COOKIE_CHARS) {
                $skipped[] = $entry['code'];
            } else {
                $next = $candidate;
            }
        }

        return ['lines' => $next, 'skipped' => $skipped];
    }
}
