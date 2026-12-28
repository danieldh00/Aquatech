<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleSupplier;
use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Purchasing\PurchaseOrderLine;
use App\Domains\Suppliers\Supplier;
use App\Domains\Webshop\DeliveryTerms;
use App\Domains\Webshop\NoStockInformation;
use App\Domains\Webshop\Orders\NoOrderStock;
use App\Domains\Webshop\Orders\OrderStock;
use App\Domains\Webshop\StockAvailability;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\WebshopOn;
use Tests\Support\ShopCustomerSession;
use Tests\TestCase;

/**
 * Delivery methods and lead times per article (ADR 0093): own rules and lead time of an article, rules per category,
 * the order article > article group > deepest category, the facts in the shop catalogue and the price answer, and the
 * check on the delivery method when an order is placed.
 */
final class DeliveryTermsTest extends TestCase
{
    use RefreshDatabase, WebshopOn, WebshopTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(StockAvailability::class, new NoStockInformation);
        $this->app->instance(OrderStock::class, new NoOrderStock);
    }

    public function test_the_delivery_terms_of_an_article_need_the_right_voorraad_and_are_checked(): void
    {
        $article = $this->shopArticle('SPR-1', 1000);
        $url = '/api/articles/'.$article->id.'/delivery';
        $valid = ['delivery_rules' => [['method' => 'pallet', 'min_qty' => 100, 'max_qty' => null], ['method' => 'dpd', 'min_qty' => 1, 'max_qty' => 99]], 'lead_days_min' => 3, 'lead_days_max' => 5];

        $this->getJson($url)->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->putJson($url, $valid)->assertForbidden();
        $this->actingAs(User::factory()->staff()->create());
        $this->putJson('/api/articles/00000000-0000-4000-8000-000000000000/delivery', $valid)->assertNotFound();
        $this->putJson($url, [...$valid, 'delivery_rules' => [['method' => 'drone', 'min_qty' => 1, 'max_qty' => null]]])->assertUnprocessable()->assertJsonValidationErrors('delivery_rules.0.method');
        $this->putJson($url, [...$valid, 'delivery_rules' => [['method' => 'dpd', 'min_qty' => 5, 'max_qty' => 2]]])->assertUnprocessable()->assertJsonValidationErrors('delivery_rules.0.max_qty');
        $this->putJson($url, [...$valid, 'lead_days_max' => null])->assertUnprocessable()->assertJsonValidationErrors('lead_days_max');
        $this->putJson($url, [...$valid, 'lead_days_max' => 2])->assertUnprocessable()->assertJsonValidationErrors('lead_days_max');

        $this->putJson($url, $valid)->assertOk()->assertJsonPath('data.delivery_rules.0.method', 'pallet')->assertJsonPath('data.lead_days_max', 5);
        $this->getJson($url)->assertOk()->assertJsonPath('data.delivery_rules.1.max_qty', 99)->assertJsonPath('data.lead_days_min', 3);
        $this->assertSame(1, DB::table('audit_log')->where('event', 'articles.delivery_updated')->count());
        $this->putJson($url, ['delivery_rules' => [], 'lead_days_min' => null, 'lead_days_max' => null])->assertOk()->assertJsonPath('data.lead_days_min', null);
    }

    public function test_rules_per_category_need_beheer_and_known_categories(): void
    {
        $category = $this->category('Buizen');
        $body = ['categories' => [['category_id' => $category->id, 'rules' => [['method' => 'pallet', 'min_qty' => 1, 'max_qty' => null]]]]];

        $this->getJson('/api/webshop/delivery-rules')->assertUnauthorized();
        $this->actingAs(User::factory()->withRights('artikelen.volledig')->create());
        $this->putJson('/api/webshop/delivery-rules', $body)->assertForbidden();
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/webshop/delivery-rules', ['categories' => [['category_id' => '00000000-0000-4000-8000-000000000000', 'rules' => []]]])
            ->assertUnprocessable()->assertJsonValidationErrors('categories.0.category_id');
        $this->putJson('/api/webshop/delivery-rules', ['categories' => [['category_id' => $category->id, 'rules' => [['method' => 'pallet', 'min_qty' => 0, 'max_qty' => null]]]]])
            ->assertUnprocessable()->assertJsonValidationErrors('categories.0.rules.0.min_qty');

        $this->putJson('/api/webshop/delivery-rules', $body)->assertOk()->assertJsonPath('categories.0.category_id', $category->id);
        $this->getJson('/api/webshop/delivery-rules')->assertOk()->assertJsonPath('categories.0.rules.0.method', 'pallet');
        $this->assertSame(1, DB::table('audit_log')->where('event', 'webshop.delivery_rules_updated')->count());
    }

    public function test_the_catalogue_gives_the_rules_that_apply_and_the_lead_time_facts(): void
    {
        $top = $this->category('Buizen');
        $deep = $this->category('PE-buis', $top);
        app(DeliveryTerms::class)->saveCategoryRules([$top->id => [['method' => 'pallet', 'min_qty' => 1, 'max_qty' => null]]]);
        $group = new Article;
        $group->forceFill(['code' => 'GRP', 'name' => 'Groep', 'unit' => 'st', 'is_group' => true, 'delivery_rules' => [['method' => 'eigen', 'min_qty' => 1, 'max_qty' => null]]])->save();
        $own = $this->shopArticle('OWN', 1000, ['category_id' => $deep->id, 'delivery_rules' => [['method' => 'dpd', 'min_qty' => 1, 'max_qty' => 10]], 'lead_days_min' => 2, 'lead_days_max' => 4]);
        $this->shopArticle('SUB', 1000, ['group_id' => $group->id, 'category_id' => $deep->id]);
        $fromCategory = $this->shopArticle('CAT', 1000, ['category_id' => $deep->id]);
        $late = $this->shopArticle('NONE', 1000);

        $supplier = new Supplier;
        $supplier->forceFill(['name' => 'Bosta'])->save();
        $link = new ArticleSupplier;
        $link->forceFill(['article_id' => $fromCategory->id, 'supplier_id' => $supplier->id, 'lead_days' => 7, 'preferred' => true])->save();
        $purchase = new PurchaseOrder;
        $purchase->forceFill(['number' => 'IO2026-0001', 'supplier_id' => $supplier->id, 'status' => PurchaseOrder::ORDERED, 'expected_on' => now()->addDays(10)->toDateString()])->save();
        $line = new PurchaseOrderLine;
        $line->forceFill(['order_id' => $purchase->id, 'article_id' => $fromCategory->id, 'code' => 'CAT', 'name' => 'Artikel CAT', 'quantity' => '5', 'received_quantity' => '0'])->save();
        // The supplier is late: a date in the past says nothing about the delivery.
        $overdue = new PurchaseOrder;
        $overdue->forceFill(['number' => 'IO2026-0002', 'supplier_id' => $supplier->id, 'status' => PurchaseOrder::ORDERED, 'expected_on' => now()->subDays(3)->toDateString()])->save();
        $overdueLine = new PurchaseOrderLine;
        $overdueLine->forceFill(['order_id' => $overdue->id, 'article_id' => $late->id, 'code' => 'NONE', 'name' => 'Artikel NONE', 'quantity' => '5', 'received_quantity' => '0'])->save();

        $catalogue = $this->getJson('/api/shop/catalogue', $this->shopHeaders())->assertOk();
        $delivery = function (string $code, string $field) use ($catalogue): mixed {
            for ($index = 0; $catalogue->json("articles.{$index}.code") !== null; $index++) {
                if ($catalogue->json("articles.{$index}.code") === $code) {
                    return $catalogue->json("articles.{$index}.delivery.{$field}");
                }
            }
            $this->fail("Artikel {$code} staat niet in de catalogus.");
        };
        $this->assertSame([['method' => 'dpd', 'min_qty' => 1, 'max_qty' => 10]], $delivery('OWN', 'rules'));
        $this->assertSame(['min' => 2, 'max' => 4], $delivery('OWN', 'lead_days'));
        $this->assertSame('eigen', $delivery('SUB', 'rules.0.method'));
        $this->assertSame('pallet', $delivery('CAT', 'rules.0.method'));
        $this->assertSame(7, $delivery('CAT', 'supplier_lead_days'));
        $this->assertSame(now()->addDays(10)->toDateString(), $delivery('CAT', 'expected_on'));
        $this->assertSame([], $delivery('NONE', 'rules'));
        $this->assertNull($delivery('NONE', 'lead_days'));
        $this->assertNull($delivery('NONE', 'expected_on'));

        $prices = $this->postJson('/api/shop/prices', ['customer_id' => null, 'lines' => [['code' => 'CAT', 'qty' => 2], ['code' => 'NONE', 'qty' => 1]]], $this->shopHeaders())->assertOk();
        $this->assertSame('pallet', $prices->json('lines.0.delivery_rules.0.method'));
        $this->assertSame([], $prices->json('lines.1.delivery_rules'));
    }

    public function test_an_order_with_a_method_the_rules_rule_out_is_refused(): void
    {
        $this->shopArticle('PAL', 1000, ['delivery_rules' => [['method' => 'dpd', 'min_qty' => 1, 'max_qty' => 9], ['method' => 'pallet', 'min_qty' => 10, 'max_qty' => null]]]);
        $customer = $this->customer('zakelijk');
        $order = fn (string $method, int $qty): array => [
            'customer_id' => $customer->id, 'name' => 'Jan Tuin', 'email' => 'jan@example.nl',
            'address' => ['name' => 'Jan Tuin', 'street' => 'Dorpsstraat', 'house_number' => '1', 'postcode' => '8071AA', 'city' => 'Nunspeet', 'country' => 'NL'],
            'form_ms' => 5000, 'shipping_method' => $method, 'shipping_excl_cents' => 0, 'payment_method' => 'rekening', 'lines' => [['code' => 'PAL', 'qty' => $qty]],
        ];
        $headers = $this->shopHeaders();

        $this->postJson('/api/shop/orders', $body = $order('dpd', 12), ShopCustomerSession::forBody($headers, $body))->assertConflict()->assertJsonPath('code', 'shipping_method_not_allowed');
        // Own transport is lighter than pallet, the heaviest allowed: ruled out too; pickup always goes.
        $this->postJson('/api/shop/orders', $body = $order('eigen', 12), ShopCustomerSession::forBody($headers, $body))->assertConflict();
        $this->postJson('/api/shop/orders', $body = $order('pallet', 12), ShopCustomerSession::forBody($headers, $body))->assertCreated();
        $this->postJson('/api/shop/orders', $body = $order('ophalen', 12), ShopCustomerSession::forBody($headers, $body))->assertCreated();
        $this->postJson('/api/shop/orders', $body = $order('dpd', 3), ShopCustomerSession::forBody($headers, $body))->assertCreated();
        // A heavier method than everything allowed takes the order along.
        $this->postJson('/api/shop/orders', $body = $order('pallet', 3), ShopCustomerSession::forBody($headers, $body))->assertCreated();
    }

    public function test_blocked_methods_follow_the_old_shop(): void
    {
        $rules = [['method' => 'dpd', 'min_qty' => 1, 'max_qty' => 9], ['method' => 'pallet', 'min_qty' => 10, 'max_qty' => null]];
        $this->assertSame([], DeliveryTerms::blockedMethods([['qty' => 5, 'rules' => []]]));
        $this->assertSame([], DeliveryTerms::blockedMethods([['qty' => 5, 'rules' => $rules]]));
        $this->assertSame(['dpd', 'eigen'], DeliveryTerms::blockedMethods([['qty' => 10, 'rules' => $rules]]));
        $this->assertSame(['dpd', 'eigen', 'pallet'], DeliveryTerms::blockedMethods([['qty' => 5, 'rules' => [['method' => 'dpd', 'min_qty' => 10, 'max_qty' => null]]]]));
        // A mixed cart goes with the heaviest method.
        $this->assertSame(['dpd', 'eigen'], DeliveryTerms::blockedMethods([['qty' => 2, 'rules' => $rules], ['qty' => 50, 'rules' => $rules]]));
    }

    public function test_an_article_of_another_organisation_is_not_found(): void
    {
        $article = $this->shopArticle('SPR-1', 1000);
        DB::table('shop_article_terms')->where('article_id', $article->id)->delete();
        DB::table('articles')->where('id', $article->id)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);
        $this->actingAs(User::factory()->staff()->create());
        $this->getJson('/api/articles/'.$article->id.'/delivery')->assertNotFound();
    }
}
