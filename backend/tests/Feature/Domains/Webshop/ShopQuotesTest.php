<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Klanten\Customer;
use App\Domains\Settings\Settings;
use App\Domains\Webshop\NoStockInformation;
use App\Domains\Webshop\StockAvailability;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Mijn account > Offertes (TAK-0044): a business customer reads the own quotes and accepts a sent quote with
 * "Akkoord, bestellen", optionally with another delivery address and a project note; nobody else gets at a quote.
 */
final class ShopQuotesTest extends TestCase
{
    use RefreshDatabase, WebshopTestHelpers;

    private const string PASSWORD = 'Tuin-Plan-2026!';

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(StockAvailability::class, new NoStockInformation);
        Mail::fake();
        $settings = app(Settings::class);
        $settings->set('modules', ['webshop' => true]);
        $settings->set('quoteProfile', ['companyName' => 'AquaTech Service', 'email' => 'info@aquatech.example']);
    }

    /**
     * @return array<string, string>
     */
    private function account(string $email, string $group): array
    {
        $session = $this->postJson('/api/shop/account/register', [
            'form_ms' => 5000, 'name' => 'Jan Tuin', 'email' => $email, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
        ], $this->shopHeaders())->assertCreated()->json('session');
        $this->assertIsString($session);
        Customer::query()->where('email', $email)->firstOrFail()->forceFill(['customer_group' => $group, 'company_name' => $group === 'zakelijk' ? 'Tuin BV' : null])->save();

        return $this->shopHeaders() + ['X-Shop-Session' => $session];
    }

    /**
     * @param  array<string, string>  $session
     */
    private function requestedQuote(array $session): string
    {
        $this->shopArticle('SPR-1', 30000);
        $id = $this->postJson('/api/shop/account/quote-requests', ['lines' => [['code' => 'SPR-1', 'qty' => 2]]], $session)->assertCreated()->json('quote.id');
        $this->assertIsString($id);

        return $id;
    }

    public function test_a_requested_quote_reads_aangevraagd_and_a_sent_one_can_be_opened_and_accepted(): void
    {
        $headers = $this->account('jan@example.nl', 'zakelijk');
        $id = $this->requestedQuote($headers);

        $this->getJson('/api/shop/account/quotes', $headers)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.status', 'aangevraagd');
        // A concept cannot be opened or accepted yet.
        $this->getJson('/api/shop/account/quotes/'.$id, $headers)->assertNotFound();

        DB::table('quotes')->where('id', $id)->update(['status' => 'verzonden', 'valid_until' => now()->addDays(10)->toDateString()]);
        $this->getJson('/api/shop/account/quotes', $headers)->assertJsonPath('data.0.status', 'ontvangen');
        $shown = $this->getJson('/api/shop/account/quotes/'.$id, $headers)->assertOk()->assertJsonPath('quote.shop_status', 'ontvangen')->assertJsonPath('quote.can_respond', true);
        $version = $shown->json('quote.version');
        $this->assertIsString($version);

        $accept = ['version' => $version, 'terms' => true, 'delivery_address' => "Tuinweg 5\n8071 AA Nunspeet", 'project_note' => 'Villa Nunspeet fase 2'];
        $this->postJson('/api/shop/account/quotes/'.$id.'/accept', ['version' => $version], $headers)->assertUnprocessable();
        $this->postJson('/api/shop/account/quotes/'.$id.'/accept', [...$accept, 'terms' => false], $headers)->assertUnprocessable();
        $this->postJson('/api/shop/account/quotes/'.$id.'/accept', [...$accept, 'delivery_address' => 'Tuinweg 5, 8071 AA Nunspeet'], $headers)->assertUnprocessable()->assertJsonValidationErrors('delivery_address');
        $this->postJson('/api/shop/account/quotes/'.$id.'/accept', [...$accept, 'version' => 'oud'], $headers)->assertConflict()->assertJsonPath('code', 'changed');
        $this->postJson('/api/shop/account/quotes/'.$id.'/accept', $accept, $headers)->assertOk()->assertJsonPath('quote.shop_status', 'geaccepteerd');

        $quote = DB::table('quotes')->where('id', $id)->first(['status', 'acceptance']);
        $this->assertNotNull($quote);
        $this->assertSame('akkoord', $quote->status);
        $evidence = json_decode(is_string($quote->acceptance) ? $quote->acceptance : '', true);
        $this->assertIsArray($evidence);
        $this->assertSame('webshop', $evidence['via']);
        $this->assertSame("Tuinweg 5\n8071 AA Nunspeet", $evidence['order_address']);
        $this->assertSame('Villa Nunspeet fase 2', $evidence['order_note']);
        // Answered once.
        $this->postJson('/api/shop/account/quotes/'.$id.'/accept', $accept, $headers)->assertConflict();
    }

    public function test_an_expired_quote_cannot_be_accepted_and_reads_verlopen(): void
    {
        $headers = $this->account('jan@example.nl', 'zakelijk');
        $id = $this->requestedQuote($headers);
        DB::table('quotes')->where('id', $id)->update(['status' => 'verzonden', 'valid_until' => now()->addDays(10)->toDateString()]);
        $version = $this->getJson('/api/shop/account/quotes/'.$id, $headers)->json('quote.version');
        DB::table('quotes')->where('id', $id)->update(['valid_until' => now()->subDay()->toDateString()]);

        $this->getJson('/api/shop/account/quotes', $headers)->assertJsonPath('data.0.status', 'verlopen');
        $this->postJson('/api/shop/account/quotes/'.$id.'/accept', ['version' => $version, 'terms' => true], $headers)->assertConflict();
    }

    public function test_only_the_business_owner_of_a_quote_gets_at_it(): void
    {
        $headers = $this->account('jan@example.nl', 'zakelijk');
        $id = $this->requestedQuote($headers);
        DB::table('quotes')->where('id', $id)->update(['status' => 'verzonden']);

        $other = $this->account('piet@example.nl', 'zakelijk');
        $this->getJson('/api/shop/account/quotes', $other)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/shop/account/quotes/'.$id, $other)->assertNotFound();
        $this->postJson('/api/shop/account/quotes/'.$id.'/accept', ['version' => 'x', 'terms' => true], $other)->assertNotFound();

        $private = $this->account('kees@example.nl', 'particulier');
        $this->getJson('/api/shop/account/quotes', $private)->assertForbidden();
        $this->getJson('/api/shop/account/quotes')->assertUnauthorized();
    }

    public function test_the_owner_downloads_the_quote_as_pdf_and_nobody_else_does(): void
    {
        $headers = $this->account('jan@example.nl', 'zakelijk');
        $id = $this->requestedQuote($headers);
        DB::table('quotes')->where('id', $id)->update(['status' => 'verzonden']);

        $response = $this->getJson('/api/shop/account/quotes/'.$id.'/pdf', $headers)->assertOk();
        $encoded = $response->json('pdf_base64');
        $this->assertIsString($encoded);
        $file = base64_decode($encoded, true);
        $this->assertIsString($file);
        $this->assertStringStartsWith('%PDF-', $file);
        $name = $response->json('file_name');
        $this->assertIsString($name);
        $this->assertStringEndsWith('.pdf', $name);

        $this->getJson('/api/shop/account/quotes/'.$id.'/pdf', $this->account('piet@example.nl', 'zakelijk'))->assertNotFound();
        $this->getJson('/api/shop/account/quotes/'.$id.'/pdf', $this->account('kees@example.nl', 'particulier'))->assertForbidden();
        $this->getJson('/api/shop/account/quotes/'.$id.'/pdf')->assertUnauthorized();
    }
}
