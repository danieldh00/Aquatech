<?php

namespace Tests\Feature\Domains\Stock;

use App\Domains\Articles\Article;
use App\Domains\Stock\StockOrderStock;
use App\Domains\Stock\StockReservation;
use App\Domains\Webshop\Orders\OrderRefused;
use App\Domains\Webshop\Orders\PaymentGateway;
use App\Domains\Webshop\Orders\ProviderPayment;
use App\Domains\Webshop\Orders\WebOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\WebshopOn;
use Tests\Feature\Domains\Webshop\WebshopTestHelpers;
use Tests\Support\OrderRows;
use Tests\TestCase;

/**
 * The reservations of webshop orders (ADR 0032): placing holds the stock in the base unit, a refusal undoes the
 * order, cancelling and an expired payment free it.
 */
final class OrderStockTest extends TestCase
{
    use OrderRows;
    use RefreshDatabase, StockTestHelpers, WebshopOn, WebshopTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(PaymentGateway::class, new class implements PaymentGateway
        {
            public function available(): bool
            {
                return true;
            }

            public function create(WebOrder $order, string $redirectUrl, string $webhookUrl): ProviderPayment
            {
                throw new \LogicException('No payment is started in these tests.');
            }

            public function fetch(string $providerId): ?ProviderPayment
            {
                return null;
            }
        });
    }

    /**
     * @param  list<array{code: string, qty: int}>  $lines
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private function order(array $lines, array $fields = []): array
    {
        return [
            'customer_id' => null,
            'name' => 'Jan Tuin',
            'email' => 'jan@example.nl',
            'address' => ['name' => 'Jan Tuin', 'street' => 'Dorpsstraat', 'house_number' => '1', 'postcode' => '8071aa', 'city' => 'Nunspeet', 'country' => 'nl'],
            'form_ms' => 5000, 'shipping_method' => 'dpd',
            'shipping_excl_cents' => 595,
            'payment_method' => 'online',
            'lines' => $lines,
            ...$fields,
        ];
    }

    private function stocked(string $code, string $quantity): Article
    {
        $article = $this->shopArticle($code, 1000);
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->receive($article, $quantity);

        return $article;
    }

    public function test_placing_reserves_the_base_units_and_a_second_order_sees_less(): void
    {
        $article = $this->stocked('SPR-1', '5');
        $this->packaging($article, 'DOOS', 3);
        $headers = $this->shopHeaders();

        $first = $this->postJson('/api/shop/orders', $this->order([['code' => 'SPR-1@DOOS', 'qty' => 1], ['code' => 'SPR-1', 'qty' => 1]]), $headers)->assertCreated();

        $reservation = StockReservation::query()->where('web_order_id', $first->json('order.id'))->sole();
        $this->assertSame($article->id, $reservation->article_id);
        $this->assertEquals(4, (float) $reservation->quantity);
        $this->postJson('/api/shop/orders', $this->order([['code' => 'SPR-1', 'qty' => 2]]), $headers)->assertConflict();
        $this->postJson('/api/shop/orders', $this->order([['code' => 'SPR-1', 'qty' => 1]]), $headers)->assertCreated();
        $this->assertSame(2, WebOrder::query()->count());
    }

    public function test_reserving_more_than_is_free_is_refused_and_leaves_nothing_behind(): void
    {
        $article = $this->stocked('SPR-2', '3');
        $reserver = $this->app->make(StockOrderStock::class);
        $order = new WebOrder;
        $order->forceFill(['id' => (string) Str::uuid7()]);

        try {
            $reserver->reserve($order, [['article_id' => $article->id, 'qty' => 2], ['article_id' => $article->id, 'qty' => 2]]);
            $this->fail('Four of three should be refused.');
        } catch (OrderRefused $refused) {
            $this->assertSame(409, $refused->status);
            $this->assertSame('cart_not_orderable', $refused->reason);
            $this->assertSame([$article->id], $refused->extra['short'] ?? null);
        }
        $this->assertSame(0, StockReservation::query()->count());
    }

    public function test_cancelling_frees_the_stock(): void
    {
        $this->stocked('SPR-3', '4');
        $placed = $this->postJson('/api/shop/orders', $this->order([['code' => 'SPR-3', 'qty' => 4]]), $this->shopHeaders())->assertCreated();
        $id = $placed->json('order.id');
        $this->assertIsString($id);
        $this->assertSame(1, StockReservation::query()->where('web_order_id', $id)->count());

        $this->actingAs(User::factory()->admin()->create());
        $this->postJson('/api/webshop/orders/'.$id.'/cancel')->assertOk()->assertJsonPath('order.status', 'geannuleerd');

        $this->assertSame(0, StockReservation::query()->where('web_order_id', $id)->count());
    }

    public function test_release_removes_only_the_reservation_of_that_order(): void
    {
        $article = $this->stocked('SPR-4', '10');
        $reserver = $this->app->make(StockOrderStock::class);
        $one = new WebOrder;
        $one->forceFill(['id' => $this->webOrderRow()]);
        $two = new WebOrder;
        $two->forceFill(['id' => $this->webOrderRow()]);
        $reserver->reserve($one, [['article_id' => $article->id, 'qty' => 3]]);
        $reserver->reserve($two, [['article_id' => $article->id, 'qty' => 2]]);

        $reserver->release($one);

        $this->assertSame(0, StockReservation::query()->where('web_order_id', $one->id)->count());
        $this->assertSame(1, StockReservation::query()->where('web_order_id', $two->id)->count());
    }
}
