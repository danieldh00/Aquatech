<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Klanten\Customer;
use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteOrderConverter;
use App\Domains\Settings\Settings;
use App\Domains\Webshop\Http\Accounts\QuoteRequestController;
use App\Domains\Webshop\NoStockInformation;
use App\Domains\Webshop\QuoteRequests\QuoteRequestMail;
use App\Domains\Webshop\StockAvailability;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Domains\Stock\StockTestHelpers;
use Tests\TestCase;

/**
 * A quote request from the cart of a business customer (ADR 0094): a concept in Quotes with the business prices, the
 * same cart within ten minutes gives the earlier quote, and only a business cart from the minimum amount qualifies.
 */
final class QuoteRequestTest extends TestCase
{
    use RefreshDatabase, StockTestHelpers, WebshopTestHelpers;

    private const string PASSWORD = 'Tuin-Plan-2026!';

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(StockAvailability::class, new NoStockInformation);
        Mail::fake();
        $settings = app(Settings::class);
        $settings->set('modules', ['webshop' => true]);
        $settings->set('quoteProfile', ['companyName' => 'AquaTech Service', 'email' => 'info@aquatech.example']);
        $settings->set('mailGraphTenantId', 'tuin.example');
        $settings->set('mailGraphClientId', '0193a1c2-7d4e-7f00-8a00-00000000c009');
        $settings->set('mailSender', 'winkel@example.nl');
        $settings->set('mailGraphSecret', 'geheim-van-graph');
    }

    /**
     * Registers a shop account and returns the session headers and its customer.
     *
     * @return array{0: array<string, string>, 1: Customer}
     */
    private function account(string $group): array
    {
        $session = $this->postJson('/api/shop/account/register', [
            'form_ms' => 5000, 'name' => 'Jan Tuin', 'email' => 'jan@example.nl', 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
        ], $this->shopHeaders())->assertCreated()->json('session');
        $this->assertIsString($session);
        $customer = Customer::query()->where('email', 'jan@example.nl')->firstOrFail();
        $customer->forceFill(['customer_group' => $group, 'company_name' => $group === 'zakelijk' ? 'Tuin BV' : null])->save();

        return [$this->shopHeaders() + ['X-Shop-Session' => $session], $customer];
    }

    public function test_a_business_customer_gets_a_concept_quote_once_per_cart(): void
    {
        $this->shopArticle('SPR-1', 30000);
        [$headers, $customer] = $this->account('zakelijk');
        $lines = ['lines' => [['code' => 'SPR-1', 'qty' => 2]]];

        $this->postJson('/api/shop/prices', ['customer_id' => $customer->id, ...$lines], $this->customerSession($customer))->assertOk()->assertJsonPath('quote_request', true);
        $made = $this->postJson('/api/shop/account/quote-requests', $lines, $headers)->assertCreated()->assertJsonPath('duplicate', false);
        $quoteId = $made->json('quote.id');

        $quote = DB::table('quotes')->where('id', $quoteId)->first(['status', 'customer_id', 'owner_id', 'title', 'internal_note', 'sent_at']);
        $this->assertNotNull($quote);
        $this->assertSame('concept', $quote->status);
        $this->assertSame($customer->id, $quote->customer_id);
        $this->assertSame(User::query()->where('email', 'jan@example.nl')->value('id'), $quote->owner_id);
        $this->assertSame('Aanvraag webshop – Tuin BV', $quote->title);
        $this->assertIsString($quote->internal_note);
        $this->assertStringContainsString('[aanvraag:', $quote->internal_note);
        $this->assertNull($quote->sent_at);
        $line = DB::table('quote_lines')->where('quote_id', $quoteId)->first(['code', 'quantity_hundredths', 'unit_price_cents', 'vat_rate']);
        $this->assertNotNull($line);
        $this->assertEquals(['SPR-1', 200, 30000, 21], [$line->code, $line->quantity_hundredths, $line->unit_price_cents, $line->vat_rate]);
        Mail::assertQueued(QuoteRequestMail::class, fn (QuoteRequestMail $mail): bool => $mail->hasTo('info@aquatech.example') && $mail->hasReplyTo('jan@example.nl'));

        // The same cart again (double click, reload): the earlier quote, no second concept and no second mail.
        $this->postJson('/api/shop/account/quote-requests', $lines, $headers)->assertOk()
            ->assertJsonPath('duplicate', true)->assertJsonPath('quote.id', $quoteId);
        $this->assertSame(1, DB::table('quotes')->count());
        Mail::assertQueued(QuoteRequestMail::class, 1);
    }

    public function test_project_fields_land_on_the_quote_and_mark_the_project_list(): void
    {
        $this->shopArticle('SPR-1', 30000);
        [$headers] = $this->account('zakelijk');
        $lines = [['code' => 'SPR-1', 'qty' => 2]];
        $listId = $this->postJson('/api/shop/account/project-lists', ['name' => 'Villa Nunspeet', 'lines' => $lines], $headers)->assertCreated()->json('list.id');
        $this->assertIsString($listId);

        $project = ['name' => 'Villa Nunspeet', 'wish_date' => now()->addDays(14)->toDateString(), 'address' => 'Tuinweg 1, 8071 AA Nunspeet', 'contact_name' => 'Piet', 'contact_phone' => '0612345678', 'remark' => 'Graag in week 3', 'ofa_number' => 'OFA-123', 'project_list_id' => $listId];
        $made = $this->postJson('/api/shop/account/quote-requests', ['lines' => $lines, 'project' => $project], $headers)->assertCreated();

        $quote = DB::table('quotes')->where('id', $made->json('quote.id'))->first(['title', 'reference', 'delivery_same', 'delivery_address', 'internal_note']);
        $this->assertNotNull($quote);
        $this->assertSame('Aanvraag webshop – Villa Nunspeet', $quote->title);
        $this->assertSame('OFA-123', $quote->reference);
        $this->assertFalse((bool) $quote->delivery_same);
        $this->assertSame('Tuinweg 1, 8071 AA Nunspeet', $quote->delivery_address);
        $this->assertIsString($quote->internal_note);
        $this->assertStringContainsString('Bron: Webshop-aanvraag', $quote->internal_note);
        $this->assertStringContainsString('Piet (0612345678)', $quote->internal_note);
        $this->assertStringContainsString('Graag in week 3', $quote->internal_note);
        $this->assertSame('offerte_aangevraagd', DB::table('shop_project_lists')->where('id', $listId)->value('status'));

        // Employees find the request with the source filter.
        $this->assertSame('webshop', DB::table('quotes')->where('id', $made->json('quote.id'))->value('source'));
        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/quotes?source=webshop')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.source', 'webshop');
        $this->getJson('/api/quotes?source=anders')->assertUnprocessable();
    }

    public function test_another_customers_project_list_and_a_past_wish_date_are_refused(): void
    {
        $this->shopArticle('SPR-1', 30000);
        [$headers] = $this->account('zakelijk');
        $lines = [['code' => 'SPR-1', 'qty' => 2]];

        $this->postJson('/api/shop/account/quote-requests', ['lines' => $lines, 'project' => ['project_list_id' => '0193a1c2-7d4e-7f00-8a00-00000000aaaa']], $headers)->assertNotFound();
        $this->postJson('/api/shop/account/quote-requests', ['lines' => $lines, 'project' => ['wish_date' => '2020-01-01']], $headers)->assertUnprocessable();
        $this->assertSame(0, DB::table('quotes')->count());
    }

    public function test_a_daily_limit_per_account_with_a_clear_message(): void
    {
        $this->shopArticle('SPR-1', 30000);
        [$headers] = $this->account('zakelijk');
        for ($qty = 2; $qty < 2 + QuoteRequestController::PER_DAY; $qty++) {
            $this->postJson('/api/shop/account/quote-requests', ['lines' => [['code' => 'SPR-1', 'qty' => $qty]]], $headers)->assertCreated();
            $this->travel(11)->minutes();
        }
        $this->postJson('/api/shop/account/quote-requests', ['lines' => [['code' => 'SPR-1', 'qty' => 50]]], $headers)
            ->assertStatus(429)->assertJsonPath('code', 'quote_request_daily_limit')
            ->assertJsonPath('message', __('webshop.quote_request_daily_limit'));
        $this->assertSame(QuoteRequestController::PER_DAY, DB::table('quotes')->count());
    }

    public function test_only_a_business_cart_from_the_minimum_amount_qualifies(): void
    {
        $this->shopArticle('SPR-1', 30000);
        $this->shopArticle('KLEIN', 1000);
        $this->postJson('/api/shop/account/quote-requests', ['lines' => [['code' => 'SPR-1', 'qty' => 2]]], $this->shopHeaders())->assertUnauthorized();

        [$headers, $customer] = $this->account('zakelijk');
        $this->postJson('/api/shop/account/quote-requests', ['lines' => []], $headers)->assertUnprocessable()->assertJsonValidationErrors('lines');
        // Below 500 euro excl. VAT, or an unknown code: not offered.
        $this->postJson('/api/shop/prices', ['customer_id' => $customer->id, 'lines' => [['code' => 'KLEIN', 'qty' => 2]]], $this->customerSession($customer))->assertJsonPath('quote_request', false);
        $this->postJson('/api/shop/account/quote-requests', ['lines' => [['code' => 'KLEIN', 'qty' => 2]]], $headers)
            ->assertConflict()->assertJsonPath('code', 'quote_request_not_possible');
        $this->postJson('/api/shop/account/quote-requests', ['lines' => [['code' => 'SPR-1', 'qty' => 2], ['code' => 'NOPE', 'qty' => 1]]], $headers)
            ->assertConflict()->assertJsonPath('code', 'quote_request_not_possible');
        // The module switch off: never.
        $this->freshShopLimits();
        app(Settings::class)->set('modules', ['webshop' => true, 'webshop-offerte' => false]);
        $this->postJson('/api/shop/account/quote-requests', ['lines' => [['code' => 'SPR-1', 'qty' => 2]]], $headers)->assertConflict();
        app(Settings::class)->set('modules', ['webshop' => true, 'webshop-offerte' => true]);
        // A private customer: never (and no quote for a guest cart without an account).
        $customer->forceFill(['customer_group' => 'particulier'])->save();
        $this->postJson('/api/shop/prices', ['customer_id' => $customer->id, 'lines' => [['code' => 'SPR-1', 'qty' => 2]]], $this->customerSession($customer))->assertJsonPath('quote_request', false);
        $this->postJson('/api/shop/account/quote-requests', ['lines' => [['code' => 'SPR-1', 'qty' => 2]]], $headers)->assertConflict();
        $this->assertSame(0, DB::table('quotes')->count());
        Mail::assertNothingQueued();
    }

    public function test_a_packaging_in_a_quote_request_is_reserved_per_piece_on_the_order(): void
    {
        $article = $this->shopArticle('SPR-1', 1000);
        $this->packaging($article, 'PAL', 48, ['business_price_cents' => 40000]);
        $this->actingAs(User::factory()->admin()->create());
        $this->receive($article, '100');
        [$headers] = $this->account('zakelijk');
        $quoteId = $this->postJson('/api/shop/account/quote-requests', ['lines' => [['code' => 'SPR-1@PAL', 'qty' => 2]]], $headers)->assertCreated()->json('quote.id');
        $this->assertIsString($quoteId);
        DB::table('quotes')->where('id', $quoteId)->update(['status' => Quote::ACCEPTED]);
        // Switched off after the request: the pallet still holds 48 pieces.
        DB::table('article_packagings')->update(['active' => false]);

        $made = app(QuoteOrderConverter::class)->convertAutomatically($quoteId);
        $this->assertNotNull($made);
        $line = DB::table('web_order_lines')->where('web_order_id', $made['order']->id)->first(['code', 'base_code', 'qty', 'stock_per', 'line_excl_cents']);
        $this->assertNotNull($line);
        $this->assertEquals(['SPR-1@PAL', 'SPR-1', 2, 48, 80000], [$line->code, $line->base_code, $line->qty, $line->stock_per, $line->line_excl_cents]);
        $this->assertSame(96.0, (float) DB::table('stock_reservations')->where('web_order_id', $made['order']->id)->sum('quantity'));
        $this->assertSame([], $made['shortages']);
    }
}
