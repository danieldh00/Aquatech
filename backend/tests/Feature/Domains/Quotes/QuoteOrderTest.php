<?php

namespace Tests\Feature\Domains\Quotes;

use App\Domains\Webshop\Orders\WebOrderPlaced;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Feature\Domains\Stock\StockTestHelpers;
use Tests\Support\FakesPdok;
use Tests\TestCase;

/**
 * An accepted quote becomes a webshop order (ADR 0129): the same totals, the discount as a line, a line in hours as
 * one line amount, free stock reserved and the rest waiting, never twice and never next to a work order or invoice.
 */
class QuoteOrderTest extends TestCase
{
    use FakesPdok;
    use RefreshDatabase;
    use StockTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakePdok();
    }

    public function test_routes_need_sign_in_beheer_and_the_own_organisation(): void
    {
        $this->getJson('/api/quotes/'.Str::uuid()->toString().'/order')->assertUnauthorized();
        $this->postJson('/api/quotes/'.Str::uuid()->toString().'/order')->assertUnauthorized();

        $this->actingAs(User::factory()->admin()->create());
        $id = $this->id($this->postJson('/api/quotes', $this->draft())->assertCreated());

        // Someone with offertes but without verkooporders may see whether there is an order, not convert.
        $this->actingAs(User::factory()->withRights('offertes.volledig', 'offertes.alle')->create());
        $this->getJson('/api/quotes/'.$id.'/order')->assertOk()->assertJsonPath('order', null);
        $this->postJson('/api/quotes/'.$id.'/order')->assertForbidden();
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->getJson('/api/quotes/'.$id.'/order')->assertForbidden();

        // Another organisation: 404.
        $this->actingAs(User::factory()->admin()->create());
        DB::table('quotes')->where('id', $id)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);
        $this->getJson('/api/quotes/'.$id.'/order')->assertNotFound();
        $this->postJson('/api/quotes/'.$id.'/order')->assertNotFound();
    }

    public function test_accepted_quote_becomes_an_order_with_the_same_totals(): void
    {
        Mail::fake();
        Event::fake([WebOrderPlaced::class]);
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/admin/modules', ['flags' => ['werkorder-automatisch' => false]])->assertOk();
        $article = $this->article('KBI.20.12');
        $this->receive($article, '1');

        $draft = [...$this->draft($article->id), 'discount_type' => 'pct', 'discount_bp' => 1000, 'discount_note' => 'vaste klant'];
        $id = $this->id($this->postJson('/api/quotes', $draft)->assertCreated());
        $this->postJson('/api/quotes/'.$id.'/order')->assertConflict()->assertJsonPath('code', 'not_accepted');

        $quote = $this->postJson('/api/quotes/'.$id.'/status', ['status' => 'akkoord'])->assertOk()->json();
        $this->assertIsArray($quote);
        // Labour next to an order: a quote from before the kinds (ADR 0172).
        DB::table('quotes')->update(['kind' => 'handel']);
        $made = $this->postJson('/api/quotes/'.$id.'/order')->assertCreated()
            ->assertJsonPath('order.status', 'nieuw')
            // A sales order made from a quote has its own number series VO (TAK-0040); the shop keeps WEB.
            ->assertJsonPath('order.number', 'VO-'.now('Europe/Amsterdam')->year.'-0001')
            ->assertJsonPath('order.total_incl_cents', $quote['total_cents'])
            // One sprinkler in stock, two wanted: one reserved, one waits.
            ->assertJsonPath('shortages.0.article_id', $article->id)
            ->assertJsonPath('shortages.0.wanted', 2)
            ->assertJsonPath('shortages.0.reserved', 1);
        $orderId = $made->json('order.id');
        $this->assertIsString($orderId);

        // The list shows where the order came from and finds it on the quote number.
        $number = $quote['number'] ?? '';
        $this->assertIsString($number);
        $this->getJson('/api/webshop/orders?source=offerte')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $orderId)->assertJsonPath('data.0.source', 'offerte');
        $this->getJson('/api/webshop/orders?source=webshop')->assertOk()->assertJsonPath('total', 0);
        $this->getJson('/api/webshop/orders?q='.urlencode($number))->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $orderId);
        Event::assertDispatched(WebOrderPlaced::class);

        $order = DB::table('web_orders')->where('id', $orderId)->first(['quote_id', 'payment_method', 'excl_cents', 'vat_cents', 'total_incl_cents', 'note']);
        $this->assertNotNull($order);
        $this->assertSame($id, $order->quote_id);
        // Without permission to order on account the customer pays up front (Melding: TAK-0371).
        $this->assertSame('online', $order->payment_method);
        $this->assertSame($quote['excl_cents'], $order->excl_cents);
        $this->assertSame($quote['vat_cents'], $order->vat_cents);

        $lines = DB::table('web_order_lines')->where('web_order_id', $orderId)->orderBy('position')->get(['article_id', 'name', 'qty', 'line_excl_cents']);
        $this->assertCount(3, $lines);
        $this->assertSame($article->id, $lines[0]->article_id);
        $this->assertSame(2, $lines[0]->qty);
        $this->assertSame(2500, $lines[0]->line_excl_cents);
        // 1,5 hours: one line amount, no article, quantity in the name.
        $this->assertNull($lines[1]->article_id);
        $this->assertSame('Aanleg (1,5 uur)', $lines[1]->name);
        $this->assertSame(1, $lines[1]->qty);
        $this->assertSame(8250, $lines[1]->line_excl_cents);
        // The discount as one line; the lines add up to the quote.
        $this->assertSame('Korting: vaste klant', $lines[2]->name);
        $this->assertSame(-1075, $lines[2]->line_excl_cents);
        $this->assertSame($quote['excl_cents'], (int) DB::table('web_order_lines')->where('web_order_id', $orderId)->sum('line_excl_cents'));
        $this->assertSame(1, DB::table('audit_log')->where('event', 'offerte_omgezet')->count());

        $this->getJson('/api/quotes/'.$id.'/order')->assertOk()->assertJsonPath('order.id', $orderId);
        $this->postJson('/api/quotes/'.$id.'/order')->assertConflict()->assertJsonPath('code', 'already_converted');
        $this->getJson('/api/webshop/orders/'.$orderId)->assertOk()->assertJsonPath('order.quote_id', $id);
    }

    public function test_a_line_with_only_a_code_reserves_the_article_of_that_code(): void
    {
        // Melding: TAK-0128. A line typed with a code but no article (API, AI connector) reserved nothing.
        Mail::fake();
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/admin/modules', ['flags' => ['werkorder-automatisch' => false]])->assertOk();
        $article = $this->article('KBI.20.12');
        $this->receive($article, '5');
        $this->article('ARCH.1', 100, ['archived_at' => now()]);

        $draft = $this->draft(null, [
            ['code' => 'arch.1', 'description' => 'Oud artikel', 'quantity' => '1', 'unit' => 'st', 'unit_price_cents' => 500, 'vat_rate' => 21, 'section' => 'materiaal'],
        ], 'kbi.20.12');
        $id = $this->id($this->postJson('/api/quotes', $draft)->assertCreated());
        $this->postJson('/api/quotes/'.$id.'/status', ['status' => 'akkoord'])->assertOk();
        // Labour next to an order: a quote from before the kinds (ADR 0172).
        DB::table('quotes')->update(['kind' => 'handel']);
        $orderId = $this->postJson('/api/quotes/'.$id.'/order')->assertCreated()->assertJsonPath('shortages', [])->json('order.id');
        $this->assertIsString($orderId);

        $lines = DB::table('web_order_lines')->where('web_order_id', $orderId)->orderBy('position')->pluck('article_id')->all();
        $this->assertSame($article->id, $lines[0]);
        // An archived article stays unlinked, as an article group would. The labour line goes to the work order
        // (TAK-0144), so the archived line is the second order line.
        $this->assertCount(2, $lines);
        $this->assertNull($lines[1]);
        $this->assertSame(2.0, (float) DB::table('stock_reservations')->where('web_order_id', $orderId)->where('article_id', $article->id)->sum('quantity'));
    }

    public function test_never_next_to_a_work_order_or_an_invoice(): void
    {
        Mail::fake();
        $this->actingAs(User::factory()->admin()->create());
        // An Installatie quote goes to a work order, never to an order (ADR 0172).
        $id = $this->id($this->postJson('/api/quotes', $this->draft())->assertCreated());
        $this->postJson('/api/quotes/'.$id.'/status', ['status' => 'akkoord'])->assertOk();
        $this->postJson('/api/quotes/'.$id.'/order')->assertConflict()->assertJsonPath('code', 'installation');

        $this->putJson('/api/admin/modules', ['flags' => ['werkorder-automatisch' => false]])->assertOk();
        $invoiced = $this->id($this->postJson('/api/quotes', $this->draft())->assertCreated());
        $this->postJson('/api/quotes/'.$invoiced.'/status', ['status' => 'akkoord'])->assertOk();
        $this->postJson('/api/quotes/'.$invoiced.'/invoice')->assertCreated();
        DB::table('quotes')->where('id', $invoiced)->update(['kind' => 'handel']);
        $this->postJson('/api/quotes/'.$invoiced.'/order')->assertConflict()->assertJsonPath('code', 'has_invoice');
        $this->assertSame(0, DB::table('web_orders')->count());
    }

    public function test_discount_over_two_vat_rates_adds_up_and_a_broken_quote_is_refused(): void
    {
        Mail::fake();
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/admin/modules', ['flags' => ['werkorder-automatisch' => false]])->assertOk();
        $draft = $this->draft(null, [['description' => 'Graszaad', 'quantity' => '3', 'unit' => 'kg', 'unit_price_cents' => 999, 'vat_rate' => 9, 'section' => 'materiaal']]);
        $id = $this->id($this->postJson('/api/quotes', [...$draft, 'discount_type' => 'amount', 'discount_cents' => 1001])->assertCreated());
        $quote = $this->postJson('/api/quotes/'.$id.'/status', ['status' => 'akkoord'])->assertOk()->json();
        $this->assertIsArray($quote);
        // Labour next to an order: a quote from before the kinds (ADR 0172).
        DB::table('quotes')->update(['kind' => 'handel']);

        $orderId = $this->postJson('/api/quotes/'.$id.'/order')->assertCreated()->assertJsonPath('order.total_incl_cents', $quote['total_cents'])->json('order.id');
        $this->assertSame(2, DB::table('web_order_lines')->where('web_order_id', $orderId)->where('line_excl_cents', '<', 0)->count());
        $this->assertSame($quote['excl_cents'], (int) DB::table('web_order_lines')->where('web_order_id', $orderId)->sum('line_excl_cents'));

        // A quote whose VAT rows are gone (old or damaged data) is refused, never a skewed order.
        $other = $this->id($this->postJson('/api/quotes', [...$draft, 'discount_type' => 'amount', 'discount_cents' => 1001])->assertCreated());
        $this->postJson('/api/quotes/'.$other.'/status', ['status' => 'akkoord'])->assertOk();
        DB::table('quotes')->where('id', $other)->update(['kind' => 'handel', 'vat_breakdown' => json_encode(['vat' => []])]);
        $this->postJson('/api/quotes/'.$other.'/order')->assertConflict()->assertJsonPath('code', 'totals_mismatch');
    }

    /**
     * @param  list<array<string, mixed>>  $extraLines
     * @return array<string, mixed>
     */
    private function draft(?string $articleId = null, array $extraLines = [], ?string $code = null): array
    {
        return [
            'title' => 'Beregening achtertuin',
            'customer' => ['name' => 'Jan Tuin', 'email' => 'klant@example.com', 'address' => "Hoofdstraat 1\n8071 AB Nunspeet"],
            'lines' => [
                ['article_id' => $articleId, 'code' => $code ?? ($articleId === null ? null : 'KBI.20.12'), 'description' => 'Sproeier', 'quantity' => '2', 'unit' => 'st', 'unit_price_cents' => 1250, 'vat_rate' => 21, 'section' => 'materiaal'],
                ['description' => 'Aanleg', 'quantity' => '1,5', 'unit' => 'uur', 'unit_price_cents' => 5500, 'vat_rate' => 21, 'section' => 'arbeid'],
                ['description' => 'Regensensor', 'quantity' => '1', 'unit' => 'st', 'unit_price_cents' => 2000, 'vat_rate' => 21, 'section' => 'materiaal', 'optional' => true, 'selected' => false],
                ...$extraLines,
            ],
        ];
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
}
