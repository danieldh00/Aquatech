<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Settings\Settings;
use App\Domains\Stock\StockReservation;
use App\Domains\Webshop\Orders\OrderPayments;
use App\Domains\Webshop\Orders\OrderReservations;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\Orders\WebOrderPaid;
use App\Domains\Webshop\Orders\WebOrderPayment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\WebshopOn;
use Tests\Feature\Domains\Orderpick\OrderpickTestHelpers;
use Tests\Feature\Domains\Stock\StockTestHelpers;
use Tests\Support\FakePayments;
use Tests\TestCase;

/**
 * What the answer of the payment provider does to an order (Melding: TAK-0547): only the asked amount, in euros, for this
 * order counts; a second attempt keeps the order open; an order paid after its hold takes its stock back.
 */
final class PaymentOutcomeTest extends TestCase
{
    use OrderpickTestHelpers, RefreshDatabase, StockTestHelpers, WebshopOn, WebshopTestHelpers;

    private FakePayments $payments;

    private string $orderId;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->payments = FakePayments::use();
        app(Settings::class)->set('shopPublicUrl', 'https://shop.test/');
        $article = $this->shopArticle('SPR-1', 1000);
        $this->actingAs(User::factory()->staff()->create());
        $this->receive($article, '10');
        $this->orderId = $this->placeOrder([['code' => 'SPR-1', 'qty' => 2]], ['payment_method' => 'online', 'customer_id' => null]);
        app(OrderPayments::class)->start($this->order());
    }

    private function order(): WebOrder
    {
        return WebOrder::query()->whereKey($this->orderId)->sole();
    }

    /** The provider says: look at this payment again. */
    private function webhook(string $payment): void
    {
        $this->post('/api/public/webshop/payments/'.$this->orderId, ['id' => $payment])->assertOk();
    }

    private function heldPieces(): int
    {
        return (int) StockReservation::query()->where('web_order_id', $this->orderId)->sum('quantity');
    }

    /**
     * @return array<string, array{?int, string, ?string}>
     */
    public static function paymentsThatDoNotCount(): array
    {
        return [
            'less than was asked' => [100, 'EUR', null],
            'the asked amount in another currency' => [null, 'USD', null],
            'a payment of another order' => [null, 'EUR', '00000000-0000-4000-8000-000000000001'],
        ];
    }

    #[DataProvider('paymentsThatDoNotCount')]
    public function test_a_payment_that_is_not_what_was_asked_never_pays_the_order(?int $amountCents, string $currency, ?string $orderId): void
    {
        Event::fake([WebOrderPaid::class]);
        $this->payments->answer('tr_1', 'paid', $amountCents, $currency, $orderId);
        $this->webhook('tr_1');

        $this->assertSame(WebOrder::PAY_OPEN, $this->order()->pay_status);
        $this->assertNull($this->order()->paid_at);
        $this->assertSame('open', WebOrderPayment::query()->sole()->status);
        Event::assertNotDispatched(WebOrderPaid::class);

        // The same payment as it was asked does count.
        $this->payments->answer('tr_1', 'paid');
        $this->webhook('tr_1');
        $this->assertSame(WebOrder::PAY_PAID, $this->order()->pay_status);
        Event::assertDispatchedTimes(WebOrderPaid::class, 1);
    }

    public function test_the_first_attempt_that_expires_leaves_the_order_open_while_the_second_one_runs(): void
    {
        // The page of the first attempt can not be opened again, so a second payment is made.
        DB::table('web_order_payments')->update(['checkout_url' => null]);
        app(OrderPayments::class)->start($this->order());
        $this->assertSame(2, $this->payments->made);

        $this->payments->answer('tr_1', 'expired');
        $this->webhook('tr_1');
        $this->assertSame(WebOrder::PAY_OPEN, $this->order()->pay_status);
        $this->assertSame(2, $this->heldPieces());

        $this->payments->answer('tr_2', 'paid');
        $this->webhook('tr_2');
        $this->assertSame(WebOrder::PAY_PAID, $this->order()->pay_status);
        $this->assertSame(2, $this->heldPieces());
    }

    public function test_the_last_attempt_that_expires_frees_the_stock(): void
    {
        $this->payments->answer('tr_1', 'expired');
        $this->webhook('tr_1');
        $this->assertSame(WebOrder::PAY_EXPIRED, $this->order()->pay_status);
        $this->assertSame(0, $this->heldPieces());
    }

    public function test_an_order_paid_after_its_hold_ran_out_takes_its_stock_back(): void
    {
        $this->payments->answer('tr_1', 'failed');
        $this->webhook('tr_1');
        $this->travel(31)->minutes();
        $this->assertSame(1, app(OrderReservations::class)->release());
        $this->assertSame(0, $this->heldPieces());

        $this->payments->answer('tr_1', 'paid');
        $this->webhook('tr_1');
        $this->assertSame(WebOrder::PAY_PAID, $this->order()->pay_status);
        $this->assertNull($this->order()->reservation_released_at);
        $this->assertSame(2, $this->heldPieces());
    }
}
