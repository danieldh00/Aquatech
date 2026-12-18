<?php

namespace Tests\Feature\Domains\Quotes;

use App\Domains\Quotes\QuoteDecisionMail;
use App\Domains\Settings\Settings;
use App\Domains\Webshop\Orders\OrderConfirmationMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Domains\Stock\StockTestHelpers;
use Tests\Support\FakesPdok;
use Tests\TestCase;

/**
 * An online acceptance makes the sales order by itself (TAK-0040, module verkooporder-automatisch): material lines at
 * the quote prices with a VO number, the labour on a work order, one combined mail to the customer.
 */
class QuoteAutoOrderTest extends TestCase
{
    use FakesPdok;
    use RefreshDatabase;
    use StockTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakePdok();
        $settings = app(Settings::class);
        $settings->set('quoteProfile', ['companyName' => 'AquaTech', 'email' => 'info@aquatech.test']);
        $settings->set('mailGraphTenantId', 'tuin.example');
        $settings->set('mailGraphClientId', '0193a1c2-7d4e-7f00-8a00-00000000c009');
        $settings->set('mailSender', 'winkel@example.nl');
        $settings->set('mailGraphSecret', 'geheim-van-graph');
    }

    public function test_online_acceptance_makes_an_order_a_labour_work_order_and_one_mail(): void
    {
        Mail::fake();
        [$token, $version, $id] = $this->sharedQuote(true);

        $this->accept($token, $version);

        $order = DB::table('web_orders')->where('quote_id', $id)->first(['id', 'number', 'source', 'excl_cents', 'total_incl_cents']);
        $this->assertNotNull($order);
        $this->assertIsString($order->id);
        $this->assertIsString($order->number);
        $this->assertSame('VO-'.now('Europe/Amsterdam')->year.'-0001', $order->number);
        $this->assertSame('offerte', $order->source);
        // Only the material (2 x 12,50), not the labour; the lines add up to the order.
        $this->assertSame(2500, $order->excl_cents);
        $this->assertSame(3025, $order->total_incl_cents);
        $this->assertSame(1, DB::table('web_order_lines')->where('web_order_id', $order->id)->count());
        $this->assertSame(1, DB::table('audit_log')->where('event', 'offerte_automatisch_omgezet')->count());

        // The work order holds the labour only: the material (and its reservation) is on the order.
        $workOrder = DB::table('work_orders')->where('quote_id', $id)->first(['data']);
        $this->assertNotNull($workOrder);
        $data = json_decode(is_string($workOrder->data) ? $workOrder->data : '', true);
        $this->assertIsArray($data);
        $this->assertSame([], $data['materials'] ?? []);

        // One mail to the customer (combined), one notice to the company; no separate acceptance mail.
        Mail::assertQueued(OrderConfirmationMail::class, 1);
        $number = $order->number;
        Mail::assertQueued(OrderConfirmationMail::class, fn (OrderConfirmationMail $mail): bool => $mail->hasTo('klant@example.com')
            && str_contains($mail->mailSubject, 'Bedankt voor uw akkoord op offerte') && str_contains($mail->mailSubject, $number));
        Mail::assertNotQueued(QuoteDecisionMail::class);

        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/webshop/orders/'.$order->id)->assertOk()->assertJsonPath('quote.id', $id);
    }

    public function test_a_quote_with_a_discount_or_staff_acceptance_keeps_the_normal_flow(): void
    {
        Mail::fake();
        [$token, $version, $id] = $this->sharedQuote(true, ['discount_type' => 'pct', 'discount_bp' => 1000]);
        $this->accept($token, $version);
        $this->assertSame(0, DB::table('web_orders')->where('quote_id', $id)->count());
        Mail::assertQueued(QuoteDecisionMail::class, 2);
        Mail::assertNotQueued(OrderConfirmationMail::class);

        Mail::fake();
        $this->actingAs(User::factory()->admin()->create());
        $other = $this->postJson('/api/quotes', $this->draft())->assertCreated()->json('id');
        $this->assertIsString($other);
        $this->postJson('/api/quotes/'.$other.'/status', ['status' => 'akkoord'])->assertOk();
        $this->assertSame(0, DB::table('web_orders')->where('quote_id', $other)->count());
    }

    public function test_an_unexpected_conversion_error_falls_back_to_work_order_and_normal_mail(): void
    {
        Mail::fake();
        [$token, $version, $id] = $this->sharedQuote(true);
        // A database failure during the conversion (not a QuoteRefused).
        DB::unprepared('CREATE FUNCTION fail_order_insert() RETURNS trigger AS $$ BEGIN RAISE EXCEPTION \'boom\'; END $$ LANGUAGE plpgsql');
        DB::unprepared('CREATE TRIGGER fail_order_insert BEFORE INSERT ON web_orders FOR EACH ROW EXECUTE FUNCTION fail_order_insert()');

        $this->accept($token, $version);

        $this->assertSame(0, DB::table('web_orders')->where('quote_id', $id)->count());
        $this->assertSame(1, DB::table('audit_log')->where('event', 'offerte_automatisch_omzetten_mislukt')->count());
        $workOrder = DB::table('work_orders')->where('quote_id', $id)->first(['data']);
        $this->assertNotNull($workOrder);
        $data = json_decode(is_string($workOrder->data) ? $workOrder->data : '', true);
        $this->assertIsArray($data);
        $this->assertNotSame([], $data['materials'] ?? []);
        Mail::assertQueued(QuoteDecisionMail::class, 2);
        Mail::assertNotQueued(OrderConfirmationMail::class);
    }

    public function test_module_off_keeps_the_normal_flow(): void
    {
        Mail::fake();
        [$token, $version, $id] = $this->sharedQuote(false);
        $this->accept($token, $version);
        $this->assertSame(0, DB::table('web_orders')->where('quote_id', $id)->count());
        Mail::assertQueued(QuoteDecisionMail::class, 2);
    }

    private function accept(string $token, string $version): void
    {
        $this->postJson('/api/public/quote/respond', ['answer' => 'akkoord', 'name' => 'Jan Tuin', 'terms' => true, 'signature' => self::signature(), 'options' => [], 'version' => $version], ['X-Offerte-Token' => $token])->assertOk();
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array{0: string, 1: string, 2: string}
     */
    private function sharedQuote(bool $moduleOn, array $extra = []): array
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/admin/modules', ['flags' => ['webshop' => $moduleOn, 'verkooporder-automatisch' => $moduleOn]])->assertOk();
        $article = $this->article('KBI.20.12');
        $this->receive($article, '5');
        $id = $this->postJson('/api/quotes', $this->draft($article->id) + $extra)->assertCreated()->json('id');
        $this->assertIsString($id);
        $url = $this->postJson('/api/quotes/'.$id.'/share')->assertOk()->json('share.url');
        $this->assertIsString($url);
        $token = substr($url, (int) strpos($url, '#t=') + 3);
        $this->app['auth']->forgetGuards();
        $version = $this->getJson('/api/public/quote', ['X-Offerte-Token' => $token])->assertOk()->json('version');
        $this->assertIsString($version);

        return [$token, $version, $id];
    }

    /**
     * @return array<string, mixed>
     */
    private function draft(?string $articleId = null): array
    {
        return [
            'title' => 'Beregening achtertuin',
            'customer' => ['name' => 'Jan Tuin', 'email' => 'klant@example.com', 'address' => "Hoofdstraat 1\n8071 AB Nunspeet"],
            'lines' => [
                ['article_id' => $articleId, 'code' => $articleId === null ? null : 'KBI.20.12', 'description' => 'Sproeier', 'quantity' => '2', 'unit' => 'st', 'unit_price_cents' => 1250, 'vat_rate' => 21, 'section' => 'materiaal'],
                ['description' => 'Aanleg', 'quantity' => '4', 'unit' => 'uur', 'unit_price_cents' => 5500, 'vat_rate' => 21, 'section' => 'arbeid'],
            ],
        ];
    }

    private static function signature(): string
    {
        $chunk = static fn (string $type, string $data): string => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
        $png = "\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NNCCCCC', 1, 1, 8, 6, 0, 0, 0))
            .$chunk('tEXt', 'Comment'."\0".str_repeat('handtekening ', 10))
            .$chunk('IDAT', (string) gzcompress("\0\0\0\0\0")).$chunk('IEND', '');

        return 'data:image/png;base64,'.base64_encode($png);
    }
}
