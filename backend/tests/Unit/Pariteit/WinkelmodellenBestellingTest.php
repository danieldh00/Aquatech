<?php

namespace Tests\Unit\Pariteit;

use App\Domains\Webshop\Checkout\CheckoutCarts;
use App\Domains\Webshop\Checkout\CheckoutView;
use App\Domains\Webshop\Checkout\ShippingQuote;
use App\Domains\Webshop\Storefront\Models\OrderPageModel;
use App\Domains\Webshop\Storefront\Models\ShopPublicContent;
use App\Domains\Webshop\Storefront\Models\ShopQuery;
use Tests\TestCase;

/**
 * Parity of the checkout and order page models built in PHP with the old storefront (Melding: TAK-0183): checkoutHandler
 * and orderHandler in storefront.js (API mode: priceCart, shippingQuote and orderTotals; orderFromApi, the returns,
 * invoice and edit clients) and checkoutModel, checkoutLoginModel, orderModel, guestNoAccessModel and
 * guestLinkInvalidModel in storefront-vue-order-model.js, on random priced carts, shipping settings, visitors and
 * forms, and on random orders, returns overviews, invoices and addresses. The golden file comes from the old code itself
 * (scripts/omzetting/pariteit/winkelmodellen.mjs).
 *
 * @phpstan-type CheckoutCase array{api: array<string, mixed>, menu: int, catalogue: int, shop: array<string, mixed>, plannerOn: bool, body: array<string, mixed>, config: array<string, mixed>, kind: string, guestAllowed: bool, viewer: array{displayName: string, email: string, companyName: string, vatNumber: string}|null, paymentOptions: list<string>, input: array<string, string>, form: array{values: array<string, string>, error: string}|null, orderKey: string, model: array<string, mixed>}
 * @phpstan-type OrderCase array{api: array<string, mixed>, menu: int, catalogue: int, shop: array<string, mixed>, plannerOn: bool, kind: string, order?: array<string, mixed>, overview?: array<string, mixed>|null, invoice?: array<string, mixed>|null, guestAccess?: bool, query?: string, model: array<string, mixed>}
 * @phpstan-type Golden array{today: string, version: string, checkoutCases: list<CheckoutCase>, orderCases: list<OrderCase>}
 */
final class WinkelmodellenBestellingTest extends TestCase
{
    /** The frozen moment of the golden file, as String(Date.now()). */
    private const string OPENED = '1781510400000';

    /** @var Golden */
    private array $golden;

    /** The same file with objects kept as objects (expected values: an empty object stays {}). */
    private \stdClass $expected;

    /** @var list<array<string, mixed>|null> The published menus of the main golden file. */
    private array $menus;

    /** @var list<array{catalogue: array<string, mixed>}> The catalogues of the main golden file. */
    private array $catalogues;

    protected function setUp(): void
    {
        parent::setUp();
        $file = (string) file_get_contents(__DIR__.'/../../Fixtures/Pariteit/winkelmodellen-bestelling.json');
        /** @var Golden $decoded */
        $decoded = json_decode($file, true, 512, JSON_THROW_ON_ERROR);
        $this->golden = $decoded;
        $expected = json_decode($file, false, 512, JSON_THROW_ON_ERROR);
        $this->assertInstanceOf(\stdClass::class, $expected);
        $this->expected = $expected;
        /** @var array{menus: list<array<string, mixed>|null>, catalogues: list<array{catalogue: array<string, mixed>}>} $main */
        $main = json_decode((string) file_get_contents(__DIR__.'/../../Fixtures/Pariteit/winkelmodellen.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->menus = $main['menus'];
        $this->catalogues = $main['catalogues'];
    }

    /**
     * Canonical JSON of a value: keys of objects sorted, lists in their order.
     */
    private static function canonical(mixed $value): string
    {
        $sort = static function (mixed $item) use (&$sort): mixed {
            if (is_object($item)) {
                $item = (array) $item;
                if ($item === []) {
                    return new \stdClass;
                }
            }
            if (! is_array($item)) {
                return $item;
            }
            $item = array_map($sort, $item);
            if (! array_is_list($item)) {
                ksort($item, SORT_STRING);
            }

            return $item;
        };

        return (string) json_encode($sort($value), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    }

    /**
     * The page inputs of one case.
     *
     * @param  array{api: array<string, mixed>, menu: int, catalogue: int, shop: array<string, mixed>, plannerOn: bool}  $case
     * @return array<string, mixed>
     */
    private function inputOf(array $case): array
    {
        $content = ShopPublicContent::from([...$case['api'], 'menu' => $this->menus[$case['menu']]]);
        $catalogue = $this->catalogues[$case['catalogue']]['catalogue'];

        return [
            'content' => $content, 'shop' => $case['shop'], 'groups' => $catalogue['groups'], 'catalogue' => $catalogue,
            'plannerOn' => $case['plannerOn'], 'version' => $this->golden['version'], 'today' => $this->golden['today'],
        ];
    }

    /**
     * Compares one model with the expected one, key by key, and the order of the keys.
     *
     * @param  array<mixed>  $model
     * @param  array<string, mixed>  $decoded
     */
    private function assertModel(object $expected, array $decoded, array $model, string $label): void
    {
        foreach ((array) $expected as $key => $value) {
            $this->assertSame(self::canonical($value), self::canonical($model[$key] ?? null), "{$label} {$key}");
        }
        $this->assertSame(array_keys($decoded), array_keys($model), "{$label} keys");
    }

    public function test_the_checkout_page_models_match_the_old_shop(): void
    {
        $this->assertCount(200, $this->golden['checkoutCases']);
        $cases = $this->expected->checkoutCases;
        $this->assertIsArray($cases);
        $compared = 0;
        foreach ($this->golden['checkoutCases'] as $index => $case) {
            if (self::hasUnchargeableShipping($case['model'])) {
                // The old shop showed a cent more or less here than the order charged (Melding: TAK-0546).
                continue;
            }
            $compared++;
            $input = $this->inputOf($case);
            $body = $case['body'];
            /** @var list<array<string, mixed>> $bodyLines */
            $bodyLines = $body['lines'];
            $rules = [];
            $lines = [];
            foreach ($bodyLines as $line) {
                $rules[(string) (is_string($line['article_id'] ?? null) ? $line['article_id'] : '')] = $line['delivery_rules'];
                unset($line['delivery_rules']);
                $lines[] = $line;
            }
            $priced = [
                'cart' => ['lines' => $lines, 'missing' => $body['missing'], 'totals' => $body['totals'], 'ok' => $body['ok']],
                'rules' => $rules, 'quote_request' => $body['quote_request'], 'shipping_class' => $body['shipping_class'],
            ];
            /** @phpstan-ignore argument.type (the golden file has the shape of CartPrices) */
            $cart = CheckoutCarts::fromPriced($priced);
            if ($case['kind'] === 'login') {
                /** @phpstan-ignore argument.type (the golden file has the shapes of ShopPageState::flags and the content) */
                $model = OrderPageModel::checkoutLogin($input, $cart, $case['guestAllowed']);
            } else {
                $viewer = $case['viewer'] ?? ['displayName' => '', 'email' => '', 'companyName' => '', 'vatNumber' => ''];
                /** @phpstan-ignore argument.type (the golden file has the shape of ShippingSettings) */
                $choice = CheckoutView::choice($cart, $case['config'], $case['input'], $viewer['vatNumber']);
                /** @phpstan-ignore argument.type (the golden file has the shapes of ShopPageState::flags and the content) */
                $model = OrderPageModel::checkout($input, $cart, $choice, $viewer, $case['paymentOptions'], $case['viewer'] === null, $case['form'], $case['orderKey'], self::OPENED);
            }
            $this->assertInstanceOf(\stdClass::class, $cases[$index]);
            $this->assertInstanceOf(\stdClass::class, $cases[$index]->model);
            $this->assertModel($cases[$index]->model, $case['model'], $model, "checkout case {$index} {$case['kind']}");
        }
        $this->assertGreaterThan(100, $compared);
    }

    /**
     * Leaves the VAT rows of an order page out of the comparison: the table, the subtotal and the tax of the measurement.
     */
    private static function withoutVatRows(mixed $model): mixed
    {
        if (data_get($model, 'page.totals') !== null) {
            data_set($model, 'page.totals.subtotal', '');
            data_set($model, 'page.totals.byRate', []);
        }
        $events = data_get($model, 'head.events');
        if (is_string($events)) {
            data_set($model, 'head.events', preg_replace('/"tax":[-\d.]+/', '"tax":0', $events));
        }

        return $model;
    }

    /**
     * Whether a private customer sees a shipping price that has no amount excl. VAT in whole cents.
     *
     * @param  array<string, mixed>  $model
     */
    private static function hasUnchargeableShipping(array $model): bool
    {
        $options = data_get($model, 'page.business') === false ? data_get($model, 'page.shipping.options') : null;
        foreach (is_array($options) ? $options : [] as $option) {
            $text = data_get($option, 'price');
            $cents = is_string($text) ? (int) preg_replace('/\D/', '', $text) : 0;
            if (ShippingQuote::charged($cents) !== $cents) {
                return true;
            }
        }

        return false;
    }

    public function test_the_order_page_models_match_the_old_shop(): void
    {
        $this->assertCount(240, $this->golden['orderCases']);
        $cases = $this->expected->orderCases;
        $this->assertIsArray($cases);
        foreach ($this->golden['orderCases'] as $index => $case) {
            $input = $this->inputOf($case);
            if ($case['kind'] === 'noAccess') {
                /** @phpstan-ignore argument.type (the golden file has the shapes of ShopPageState::flags and the content) */
                $model = OrderPageModel::guestNoAccess($input);
            } elseif ($case['kind'] === 'linkInvalid') {
                /** @phpstan-ignore argument.type (the golden file has the shapes of ShopPageState::flags and the content) */
                $model = OrderPageModel::guestLinkInvalid($input);
            } else {
                $guestAccess = $case['guestAccess'] ?? false;
                $order = OrderPageModel::fromApi($case['order'] ?? [], ! $guestAccess);
                $returns = OrderPageModel::returnsFromApi($case['overview'] ?? []);
                $options = OrderPageModel::options(ShopQuery::parse($case['query'] ?? ''), $order, OrderPageModel::invoiceFromApi($case['invoice'] ?? null), $guestAccess, false, $returns);
                /** @phpstan-ignore argument.type (the golden file has the shapes of ShopPageState::flags and the content) */
                $model = OrderPageModel::order($input, $order, $options);
            }
            $this->assertInstanceOf(\stdClass::class, $cases[$index]);
            $this->assertInstanceOf(\stdClass::class, $cases[$index]->model);
            $shipping = data_get($cases[$index]->model, 'page.shipping');
            if ($shipping instanceof \stdClass && is_string($shipping->caption)) {
                // Deliberately different: the old shop left the name of the shipping row empty (Melding: TAK-0392).
                $shipping->caption = (data_get($case, 'order.shipping_method') === 'ophalen' ? 'Ophalen' : 'Verzending').$shipping->caption;
            }
            // The VAT rows come from the calculation of the order itself (ManualOrders::vatRowsOf, OrderTotalsTest); the random
            // amounts of these cases do not add up to an order (Melding: TAK-0546).
            $expected = self::withoutVatRows($cases[$index]->model);
            $this->assertInstanceOf(\stdClass::class, $expected);
            $model = self::withoutVatRows($model);
            $this->assertIsArray($model);
            $this->assertModel($expected, $case['model'], $model, "order case {$index} {$case['kind']} ?".($case['query'] ?? ''));
        }
    }
}
