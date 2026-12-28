<?php

namespace Tests\Unit\Pariteit;

use App\Domains\Webshop\Checkout\ShippingQuote;
use App\Domains\Webshop\Storefront\Models\CartPageModel;
use App\Domains\Webshop\Storefront\Models\ShopCatalogue;
use App\Domains\Webshop\Storefront\Models\ShopPublicContent;
use App\Domains\Webshop\Storefront\Models\ShopQuery;
use Tests\TestCase;

/**
 * Parity of the cart page model built in PHP with the old storefront (Melding: TAK-0183): cartHandler in storefront.js
 * (API mode, priceCart and shippingQuote of api-web-orders.js) and cartPageModel in storefront-vue-cart-model.js, on
 * random priced carts as the price API answers them, shipping settings, queries of the address, last-list cookies,
 * payment methods and visitor flags. The golden file comes from the old code itself
 * (scripts/omzetting/pariteit/winkelmodellen.mjs).
 *
 * @phpstan-type Golden array{today: string, version: string, feed: array<string, mixed>, cases: list<array{api: array<string, mixed>, menu: int, shop: array<string, mixed>, plannerOn: bool, body: array<string, mixed>, config: array<string, mixed>, paymentOptions: list<string>, businessCustomer: bool, query: string, cookie: string, model: array<string, mixed>}>}
 */
final class WinkelmodellenWinkelwagenTest extends TestCase
{
    /** @var Golden */
    private array $golden;

    /** The same file with objects kept as objects (expected values: an empty object stays {}). */
    private \stdClass $expected;

    /** @var list<array<string, mixed>|null> The published menus of the main golden file. */
    private array $menus;

    protected function setUp(): void
    {
        parent::setUp();
        $file = (string) file_get_contents(__DIR__.'/../../Fixtures/Pariteit/winkelmodellen-winkelwagen.json');
        /** @var Golden $decoded */
        $decoded = json_decode($file, true, 512, JSON_THROW_ON_ERROR);
        $this->golden = $decoded;
        $expected = json_decode($file, false, 512, JSON_THROW_ON_ERROR);
        $this->assertInstanceOf(\stdClass::class, $expected);
        $this->expected = $expected;
        /** @var array{menus: list<array<string, mixed>|null>} $main */
        $main = json_decode((string) file_get_contents(__DIR__.'/../../Fixtures/Pariteit/winkelmodellen.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->menus = $main['menus'];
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

    public function test_the_cart_page_models_match_the_old_shop(): void
    {
        $this->assertCount(240, $this->golden['cases']);
        foreach ($this->golden['cases'] as $index => $case) {
            $content = ShopPublicContent::from([...$case['api'], 'menu' => $this->menus[$case['menu']]]);
            $catalogue = ShopCatalogue::build($this->golden['feed'], $content['tree']);
            /** @var list<array<string, mixed>> $groups */
            $groups = $catalogue['groups'];
            $input = [
                'content' => $content, 'shop' => $case['shop'], 'groups' => $groups, 'catalogue' => $catalogue,
                'plannerOn' => $case['plannerOn'], 'version' => $this->golden['version'], 'today' => $this->golden['today'],
            ];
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
            /** @phpstan-ignore argument.type, argument.type, argument.type (the golden file has the shapes of CartPrices, ShippingSettings and ShopPageState::flags) */
            $model = CartPageModel::of($priced, $case['config'], ShopQuery::parse($case['query']), $input, [
                'paymentOptions' => $case['paymentOptions'],
                'quoteRequest' => $case['businessCustomer'] && $body['quote_request'] === true,
                'projectList' => $case['businessCustomer'],
                'continuePath' => CartPageModel::lastListPath($case['cookie']),
            ]);
            $label = "case {$index} ?{$case['query']}";
            $cases = $this->expected->cases;
            $this->assertIsArray($cases);
            $this->assertInstanceOf(\stdClass::class, $cases[$index]);
            $expected = $cases[$index]->model;
            $shipping = data_get($expected, 'page.shipping');
            if ($shipping instanceof \stdClass && $shipping->excl === false && is_numeric($shipping->price)) {
                // Deliberately different: the price is the amount that is charged, at most a cent off (Melding: TAK-0546).
                $charged = ShippingQuote::charged((int) round((float) $shipping->price * 100));
                $shipping->price = $charged % 100 === 0 ? intdiv($charged, 100) : $charged / 100;
            }
            foreach ((array) $expected as $key => $value) {
                $this->assertSame(self::canonical($value), self::canonical($model[$key] ?? null), "{$label} {$key}");
            }
            $this->assertSame(array_keys($case['model']), array_keys($model), "{$label} keys");
        }
    }
}
