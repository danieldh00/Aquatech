<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Articles\ArticleSupplier;
use App\Domains\Settings\Settings;
use App\Domains\Suppliers\Supplier;
use App\Domains\Webshop\DeliveryTerms;
use App\Domains\Webshop\Orders\OrderConfirmationText;
use App\Domains\Webshop\ShippingSettings;
use App\Domains\Webshop\Storefront\Models\ShopCards;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\WebshopOn;
use Tests\Feature\Domains\Stock\StockTestHelpers;
use Tests\Support\FakePayments;
use Tests\TestCase;

/**
 * The lead time of "In nalevering" in the shop (Melding: TAK-0633): one number or a range, always in working days and in the same
 * words on the product page, the cards, the cart, the checkout and for goods still to deliver, plus the explanation behind the "?".
 */
final class LeadTimeShopTest extends TestCase
{
    use AnswersWithoutOldShop, RefreshDatabase, StockTestHelpers, WebshopOn, WebshopTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::store('file')->flush();
        config(['inertia.ssr.url' => 'http://ssr.test:13714', 'inertia.ssr.ensure_bundle_exists' => false, 'inertia.ssr.enabled' => true]);
        Http::fake(['ssr.test:13714/*' => Http::response(['head' => [], 'body' => '<div id="app"></div>'])]);
        $this->actingAs(User::factory()->admin()->create());
    }

    protected function tearDown(): void
    {
        Cache::store('file')->flush();
        parent::tearDown();
    }

    /** @return array<mixed> the model of the last page that was drawn, with one piece of the article in the cart */
    private function model(string $uri, string $code): array
    {
        Cache::store('file')->flush();
        parse_str((string) parse_url($uri, PHP_URL_QUERY), $query);
        $cart = 'aquatech_winkelwagen='.rtrim(strtr(base64_encode((string) json_encode([[$code, 1]])), '+/', '-_'), '=');
        $response = $this->app->handle(new Request($query, [], [], [], [], ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => $uri, 'QUERY_STRING' => (string) parse_url($uri, PHP_URL_QUERY), 'SERVER_NAME' => 'localhost', 'HTTP_HOST' => 'localhost', 'REMOTE_ADDR' => '203.0.113.9', 'HTTP_COOKIE' => $cart]));
        TestResponse::fromBaseResponse($response)->assertOk();
        $model = null;
        Http::assertSent(static function (ClientRequest $request) use (&$model): bool {
            $model = data_get($request->data(), 'props.model') ?? $model;

            return true;
        });
        $this->assertIsArray($model);

        return $model;
    }

    public function test_a_range_reads_the_same_on_the_product_page_the_card_the_cart_and_the_checkout(): void
    {
        $category = $this->category('Proefdelen', $this->category('Proefgroep'));
        $this->shopArticle('NAL-1', 1000, ['name' => 'Pomp', 'category_id' => $category->id, 'stock_managed' => false, 'stock_display' => 'nalevering', 'stock_display_days' => 10, 'stock_display_days_min' => 5]);
        $shipping = ShippingSettings::defaults();
        $shipping['carriers']['dpd']['zones'] = [['country' => 'NL', 'name' => 'Nederland', 'free_from_cents' => 0, 'tiers' => [['up_to_grams' => 30000, 'price_cents' => 695]], 'qty_tiers' => []]];
        app(ShippingSettings::class)->save($shipping);

        FakePayments::use();
        app(Settings::class)->set('modules', ['webshop' => true, 'webshop-bestellen' => true, 'webshop-gast' => true]);

        $sentence = 'Leverbaar in 5-10 werkdagen';
        $this->assertSame($sentence, data_get($this->model('/product/pomp-nal-1/', 'NAL-1'), 'ownStock.text'));
        $this->assertStringContainsString('"stockLabel":{"text":"'.$sentence.'"', (string) json_encode($this->model('/categorie/proefdelen-ff1758/', 'NAL-1')));
        // The own lead time goes before the 1-2 days of DPD.
        $cart = (string) json_encode($this->model('/winkelwagen/', 'NAL-1'));
        $this->assertStringContainsString('leverbaar in 5-10 werkdagen', $cart);
        $checkout = (string) json_encode($this->model('/afrekenen/?gast=1', 'NAL-1'));
        $this->assertStringContainsString($sentence, $checkout);
        $this->assertDoesNotMatchRegularExpression('/\d dag/', $cart.$checkout);
    }

    public function test_one_number_a_missing_lead_time_and_the_supplier_in_calendar_days(): void
    {
        $this->shopArticle('EEN', 1000, ['name' => 'Een', 'stock_display' => 'nalevering', 'stock_display_days' => 1]);
        $bought = $this->shopArticle('KOOP', 1000, ['name' => 'Koop']);
        $supplier = new Supplier;
        $supplier->forceFill(['name' => 'Leverancier'])->save();
        (new ArticleSupplier)->forceFill(['article_id' => $bought->id, 'supplier_id' => $supplier->id, 'lead_days' => 7, 'preferred' => true])->save();

        $this->assertSame('Leverbaar in 1 werkdag', data_get($this->model('/product/een-een/', 'EEN'), 'ownStock.text'));
        // Nothing filled in: no new text.
        $this->assertSame('In nalevering', ShopCards::display('nalevering', null, 0)['text'] ?? null);
        // Seven calendar days of the supplier are five working days, on top of the 1-2 of DPD.
        $this->assertSame('Leverbaar in 6-7 werkdagen', $this->model('/product/koop-koop/', 'KOOP')['leadText']);
    }

    public function test_goods_still_to_deliver_show_the_own_lead_time_without_an_expected_date(): void
    {
        $range = $this->shopArticle('NAL-1', 1000, ['stock_display' => 'nalevering', 'stock_display_days' => 10, 'stock_display_days_min' => 5]);
        $own = $this->shopArticle('EIGEN', 1000, ['lead_days_min' => 3, 'lead_days_max' => 3]);
        $none = $this->shopArticle('GEEN', 1000);

        $this->assertEquals([$range->id => 'Leverbaar in 5-10 werkdagen', $own->id => 'Leverbaar in 3 werkdagen'], app(DeliveryTerms::class)->leadSentences([$range->id, $own->id, $none->id]));
    }

    public function test_the_explanation_is_set_once_and_comes_back_when_emptied(): void
    {
        $this->shopArticle('NAL-1', 1000, ['name' => 'Pomp', 'stock_display' => 'nalevering', 'stock_display_days' => 5]);
        $this->assertArrayNotHasKey('leadHelp', (array) $this->model('/product/pomp-nal-1/', 'NAL-1')['layout']);

        $settings = $this->getJson('/api/webshop/shipping')->assertOk()->assertJsonPath('shipping.lead_help', ShippingSettings::LEAD_HELP)->json('shipping');
        $this->assertIsArray($settings);
        $this->putJson('/api/webshop/shipping', [...$settings, 'lead_help' => str_repeat('x', 301)])->assertUnprocessable()->assertJsonValidationErrors('lead_help');
        $this->putJson('/api/webshop/shipping', [...$settings, 'lead_help' => 'In drukke tijden <b>langer</b>.'])->assertOk();
        $this->assertSame('In drukke tijden <b>langer</b>.', data_get($this->model('/product/pomp-nal-1/', 'NAL-1'), 'layout.leadHelp'));
        $this->putJson('/api/webshop/shipping', [...$settings, 'lead_help' => ''])->assertOk()->assertJsonPath('shipping.lead_help', ShippingSettings::LEAD_HELP);
    }

    public function test_the_mail_never_ends_in_a_loose_sentence_when_the_text_is_missing(): void
    {
        $order = ['shipping' => ['method' => 'dpd'], 'eta' => ['text' => '', 'min' => 1, 'max' => 2, 'day_type' => 'working']];
        /** @phpstan-ignore argument.type (only the fields that the sentence reads) */
        $this->assertStringStartsWith('Levertijd op aanvraag', OrderConfirmationText::etaSentence($order));
    }
}
