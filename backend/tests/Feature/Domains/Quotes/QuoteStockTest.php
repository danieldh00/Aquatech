<?php

namespace Tests\Feature\Domains\Quotes;

use App\Domains\Webshop\Orders\OrderStock;
use App\Domains\Webshop\Orders\WebOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Feature\Domains\Stock\StockTestHelpers;
use Tests\Support\FakesPdok;
use Tests\TestCase;

/**
 * Melding: TAK-0331 (audit F-04, F-07). A quote line with a fractional quantity keeps its stock effect when the quote
 * becomes a sales order, and the final invoice of a quote without work order or order books its articles off.
 */
final class QuoteStockTest extends TestCase
{
    use FakesPdok;
    use RefreshDatabase;
    use StockTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakePdok();
    }

    public function test_a_fractional_quote_line_books_its_stock_off_with_the_order_and_back_when_it_is_cancelled(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/admin/modules', ['flags' => ['webshop' => true, 'werkorder-automatisch' => false, 'verkooporder-automatisch' => false]])->assertOk();
        $article = $this->article('SLANG.16');
        $this->receive($article, '10', 100);
        $id = $this->id($this->postJson('/api/quotes', $this->draft($article->id, '2,5'))->assertCreated());
        $this->postJson('/api/quotes/'.$id.'/status', ['status' => 'akkoord'])->assertOk();

        $made = $this->postJson('/api/quotes/'.$id.'/order')->assertCreated();
        $orderId = $made->json('order.id');
        $this->assertIsString($orderId);

        // One order line of 1 x the amount (no article on it) and the 2,5 m leave the stock.
        $this->assertSame(1, DB::table('web_order_lines')->where('web_order_id', $orderId)->whereNull('article_id')->where('qty', 1)->count());
        $this->assertSame(7.5, $this->onHand($article->id));
        $number = $made->json('order.number');
        $this->assertIsString($number);
        $this->assertSame('offerte-order:'.$number, DB::table('stock_movements')->where('article_id', $article->id)->where('kind', 'afboeking')->value('source'));

        // Cancelling the order puts it back, once.
        $this->postJson('/api/webshop/orders/'.$orderId.'/cancel')->assertOk();
        $this->assertSame(10.0, $this->onHand($article->id));

        // Returning again books nothing: the movements of the order net to zero.
        app(OrderStock::class)->returnFractions(WebOrder::query()->findOrFail($orderId));
        $this->assertSame(10.0, $this->onHand($article->id));
    }

    public function test_a_quote_invoice_without_work_order_or_order_books_its_articles_off(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/admin/modules', ['flags' => ['werkorder-automatisch' => false, 'verkooporder-automatisch' => false]])->assertOk();
        $article = $this->article('SLANG.16');
        $this->receive($article, '10', 100);
        $id = $this->id($this->postJson('/api/quotes', $this->draft($article->id, '2,5'))->assertCreated());
        $this->postJson('/api/quotes/'.$id.'/status', ['status' => 'akkoord'])->assertOk();

        $invoice = $this->postJson('/api/quotes/'.$id.'/invoice')->assertCreated()->json('invoice_id');
        $this->assertIsString($invoice);
        $this->assertSame(10.0, $this->onHand($article->id));
        $this->postJson('/api/invoices/'.$invoice.'/finalize')->assertOk();
        $this->assertSame(7.5, $this->onHand($article->id));
        $this->assertTrue((bool) DB::table('invoices')->where('id', $invoice)->value('stock_booked'));

        // The credit note books back what the invoice booked.
        $credit = $this->postJson('/api/invoices/'.$invoice.'/credit')->assertCreated()->json('id');
        $this->assertIsString($credit);
        $this->postJson('/api/invoices/'.$credit.'/finalize')->assertOk();
        $this->assertSame(10.0, $this->onHand($article->id));
    }

    public function test_a_quote_invoice_next_to_a_work_order_leaves_the_stock_to_the_work_order(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/admin/modules', ['flags' => ['werkorder-automatisch' => false, 'verkooporder-automatisch' => false]])->assertOk();
        $article = $this->article('SLANG.16');
        $this->receive($article, '10', 100);
        $id = $this->id($this->postJson('/api/quotes', [...$this->draft($article->id, '2'), 'kind' => 'installatie'])->assertCreated());
        $this->postJson('/api/quotes/'.$id.'/status', ['status' => 'akkoord'])->assertOk();
        $this->postJson('/api/workorders', ['quote_id' => $id])->assertCreated();

        // The work order reserves the material; the quote invoice does not take it out of stock a second time.
        $invoice = $this->postJson('/api/quotes/'.$id.'/invoice');
        if ($invoice->status() === 201) {
            $invoiceId = $invoice->json('invoice_id');
            $this->assertIsString($invoiceId);
            $this->postJson('/api/invoices/'.$invoiceId.'/finalize')->assertOk();
        }
        $this->assertSame(10.0, $this->onHand($article->id));
        $this->assertSame(0, DB::table('stock_movements')->where('article_id', $article->id)->where('source', 'like', 'factuur:%')->count());
    }

    /**
     * @return array<string, mixed>
     */
    private function draft(string $articleId, string $quantity): array
    {
        return [
            'title' => 'Beregening achtertuin',
            'customer' => ['name' => 'Jan Tuin', 'email' => 'klant@example.com', 'address' => "Hoofdstraat 1\n8071 AB Nunspeet"],
            'lines' => [
                ['article_id' => $articleId, 'code' => 'SLANG.16', 'description' => 'Slang', 'quantity' => $quantity, 'unit' => 'm', 'unit_price_cents' => 250, 'vat_rate' => 21, 'section' => 'materiaal'],
            ],
        ];
    }

    private function onHand(string $articleId): float
    {
        $onHand = DB::table('stock_levels')->where('article_id', $articleId)->value('on_hand');

        return is_numeric($onHand) ? (float) $onHand : 0.0;
    }

    /**
     * @param  TestResponse<Response>  $response
     */
    private function id(TestResponse $response): string
    {
        $id = $response->json('id');
        $this->assertIsString($id);

        return $id;
    }

    public function test_an_order_with_a_fractional_line_can_be_cancelled_after_its_article_was_archived(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/admin/modules', ['flags' => ['webshop' => true, 'werkorder-automatisch' => false, 'verkooporder-automatisch' => false]])->assertOk();
        $article = $this->article('SLANG.16');
        $this->receive($article, '10', 100);
        $id = $this->id($this->postJson('/api/quotes', $this->draft($article->id, '2,5'))->assertCreated());
        $this->postJson('/api/quotes/'.$id.'/status', ['status' => 'akkoord'])->assertOk();
        $orderId = $this->postJson('/api/quotes/'.$id.'/order')->assertCreated()->json('order.id');
        $this->assertIsString($orderId);
        $article->forceFill(['archived_at' => now()])->save();

        $this->postJson('/api/webshop/orders/'.$orderId.'/cancel')->assertOk();

        $this->assertSame(10.0, $this->onHand($article->id));
    }
}
