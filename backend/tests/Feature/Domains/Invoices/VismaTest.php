<?php

namespace Tests\Feature\Domains\Invoices;

use App\Domains\Invoices\Visma\VismaInvoice;
use App\Domains\Invoices\Visma\VismaLogEntry;
use App\Domains\Invoices\Visma\VismaSettings;
use App\Domains\Settings\Modules;
use App\Domains\Settings\Setting;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

/**
 * The Visma connection (ADR 0051): app registration, connecting with OAuth, sending invoices and customers, the
 * controls and the log. Visma is faked; no call leaves the test.
 */
final class VismaTest extends TestCase
{
    use RefreshDatabase;

    private const string ARTICLE = '11111111-2222-3333-4444-555555555555';

    private const string TERMS = 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';

    /** @var list<string> */
    private array $calls = [];

    /** @var array<string, mixed> */
    private array $invoiceAnswer = ['Id' => '99999999-8888-7777-6666-555555555555', 'InvoiceNumber' => '1001'];

    private int $invoiceStatus = 201;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            $url = $request->url();
            $this->calls[] = $request->method().' '.preg_replace('/^https:\/\/[^\/]+/', '', $url);
            if (str_ends_with($url, '/connect/token')) {
                return Http::response(['access_token' => 'access-1', 'refresh_token' => 'refresh-1', 'expires_in' => 3600, 'scope' => 'ea:api offline_access ea:sales']);
            }
            if (str_ends_with($url, '/connect/revocation')) {
                return Http::response('', 200);
            }
            if (str_contains($url, '/companysettings')) {
                return Http::response(['Name' => 'Testadministratie']);
            }
            if (str_contains($url, '/customers?')) {
                return Http::response(['Data' => [], 'Meta' => ['TotalNumberOfPages' => 1]]);
            }
            if (str_ends_with($url, '/customers')) {
                return Http::response(['Id' => '12345678-1234-1234-1234-123456789012'], 201);
            }
            if (str_ends_with($url, '/customerinvoices')) {
                return Http::response($this->invoiceAnswer, $this->invoiceStatus);
            }
            if (str_contains($url, '/articles')) {
                return Http::response(['Data' => [['Id' => self::ARTICLE, 'Number' => 'A1', 'Name' => 'Omzet', 'IsActive' => true]], 'Meta' => ['TotalNumberOfPages' => 1]]);
            }
            if (str_contains($url, '/termsofpayments')) {
                return Http::response(['Data' => [['Id' => self::TERMS, 'Name' => '14 dagen', 'NumberOfDays' => 14]], 'Meta' => ['TotalNumberOfPages' => 1]]);
            }

            return Http::response(['Message' => 'onbekend'], 404);
        });
    }

    public function test_routes_need_sign_in_and_the_right_facturen(): void
    {
        $this->getJson('/api/visma')->assertUnauthorized();
        $this->postJson('/api/visma/sync')->assertUnauthorized();

        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->getJson('/api/visma')->assertForbidden();
        $this->getJson('/api/visma/log')->assertForbidden();
        $this->putJson('/api/visma/app', ['client_id' => 'x', 'environment' => 'sandbox'])->assertForbidden();
        $this->postJson('/api/visma/connect')->assertForbidden();
        $this->postJson('/api/visma/sync')->assertForbidden();
        $this->postJson('/api/visma/invoices/'.(string) Str::uuid())->assertForbidden();
    }

    public function test_unknown_or_foreign_invoice_gives_404(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $foreign = $this->finalInvoice();
        DB::table('invoices')->where('id', $foreign)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);

        foreach ([(string) Str::uuid(), $foreign] as $id) {
            $this->getJson('/api/visma/invoices/'.$id)->assertNotFound();
            $this->postJson('/api/visma/invoices/'.$id)->assertNotFound();
        }
    }

    public function test_app_registration_keeps_the_secret_hidden_and_checks_the_redirect_uri(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->putJson('/api/visma/app', ['client_id' => 'aquatech', 'environment' => 'sandbox', 'redirect_uri' => 'http://example.com/elders'])
            ->assertUnprocessable()->assertJsonValidationErrors('redirect_uri');
        $answer = $this->putJson('/api/visma/app', ['client_id' => 'aquatech', 'environment' => 'sandbox', 'client_secret' => 'geheim-12345'])->assertOk()
            ->assertJsonPath('app.client_id', 'aquatech')->assertJsonPath('app.secret_set', true)->assertJsonPath('configured', true);
        $this->assertStringNotContainsString('geheim-12345', (string) $answer->getContent());
        $stored = Setting::query()->where('key', 'vismaSecrets')->value('value');
        $this->assertStringNotContainsString('geheim-12345', (string) json_encode($stored));

        app(VismaSettings::class)->setRefreshToken('refresh-0');
        $this->putJson('/api/visma/app', ['client_id' => 'ander', 'environment' => 'sandbox'])->assertStatus(409)->assertJsonPath('code', 'disconnect_first');
    }

    public function test_connect_with_oauth_and_disconnect(): void
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user);
        $this->putJson('/api/visma/app', ['client_id' => 'aquatech', 'environment' => 'sandbox', 'client_secret' => 'geheim-12345',
            'redirect_uri' => 'https://hub.example.com'.VismaSettings::CALLBACK_PATH])->assertOk();

        $url = $this->postJson('/api/visma/connect')->assertOk()->json('url');
        $this->assertIsString($url);
        $this->assertStringStartsWith('https://identity-sandbox.test.vismaonline.com/connect/authorize?', $url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $this->assertSame('aquatech', $query['client_id']);
        $state = $query['state'];
        $this->assertIsString($state);

        // Another user cannot finish this sign-in.
        $this->actingAs(User::factory()->admin()->create());
        $this->postJson('/api/visma/callback', ['state' => $state, 'code' => 'abc'])->assertStatus(400)->assertJsonPath('code', 'invalid_state');

        // The state is for one use: start again as the right user.
        $this->actingAs($user);
        $again = $this->postJson('/api/visma/connect')->json('url');
        $this->assertIsString($again);
        parse_str((string) parse_url($again, PHP_URL_QUERY), $query);
        $this->postJson('/api/visma/callback', ['state' => $query['state'], 'code' => 'abc'])->assertOk()
            ->assertJsonPath('connected', true)->assertJsonPath('settings.company_name', 'Testadministratie');
        $this->assertSame('refresh-1', app(VismaSettings::class)->refreshToken());

        $this->postJson('/api/visma/disconnect')->assertOk()->assertJsonPath('connected', false)->assertJsonPath('revoked', true);
        $this->assertSame('', app(VismaSettings::class)->refreshToken());
        $this->assertContains('POST /connect/revocation', $this->calls);
        $this->assertSame(['verbroken', 'verbonden'], array_slice(VismaLogEntry::query()->orderByDesc('created_at')->pluck('kind')->all(), 0, 2));
    }

    public function test_sync_sends_the_customer_once_and_each_invoice_once(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->connect();
        $first = $this->finalInvoice();
        $second = $this->finalInvoice();

        $this->postJson('/api/visma/sync')->assertOk()->assertJsonPath('sent', 2)->assertJsonPath('failed', 0)->assertJsonPath('status.pending', 0);
        $this->assertSame(1, count(array_filter($this->calls, static fn (string $call): bool => $call === 'POST /v2/customers')));
        $this->assertSame(2, count(array_filter($this->calls, static fn (string $call): bool => $call === 'POST /v2/customerinvoices')));
        $this->getJson('/api/visma/invoices/'.$first)->assertOk()->assertJsonPath('sent', true)->assertJsonPath('visma_number', '1001');

        // Nothing waits any more: a second round and a push by hand send nothing.
        $this->postJson('/api/visma/sync')->assertOk()->assertJsonPath('sent', 0);
        $this->postJson('/api/visma/invoices/'.$second)->assertOk()->assertJsonPath('sent', true);
        $this->assertSame(2, count(array_filter($this->calls, static fn (string $call): bool => $call === 'POST /v2/customerinvoices')));
    }

    public function test_a_credit_note_points_to_the_credited_invoice_in_visma(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->connect();
        $invoice = $this->finalInvoice();
        $this->postJson('/api/visma/invoices/'.$invoice)->assertOk();
        $credit = $this->postJson('/api/invoices/'.$invoice.'/credit')->assertCreated()->json('id');
        $this->assertIsString($credit);
        $this->postJson('/api/invoices/'.$credit.'/finalize')->assertOk();

        $this->postJson('/api/visma/invoices/'.$credit)->assertOk();
        Http::assertSent(static fn (Request $request): bool => str_ends_with($request->url(), '/customerinvoices')
            && ($request->data()['IsCreditInvoice'] ?? null) === true
            && ($request->data()['CreditedInvoiceId'] ?? null) === '99999999-8888-7777-6666-555555555555');
    }

    public function test_a_missing_article_or_a_refusal_lands_on_the_invoice_and_in_the_log(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->connect(articles: false);
        $invoice = $this->finalInvoice();

        $this->postJson('/api/visma/invoices/'.$invoice)->assertStatus(409)->assertJsonPath('code', 'no_article');
        $this->getJson('/api/visma/invoices/'.$invoice)->assertJsonPath('sent', false);
        $error = VismaInvoice::query()->value('error');
        $this->assertIsString($error);
        $this->assertStringContainsString('Kies in Beheer > Visma een artikel', $error);

        $this->connect();
        $this->invoiceStatus = 400;
        $this->invoiceAnswer = ['Message' => 'Ongeldige datum'];
        $this->postJson('/api/visma/sync')->assertOk()->assertJsonPath('failed', 1)->assertJsonPath('errors.0', 'Visma: Ongeldige datum');
        $this->postJson('/api/visma/sync')->assertOk()->assertJsonPath('failed', 1);
        // The same failure twice is one line with a counter.
        $this->getJson('/api/visma/log?errors=1')->assertOk()->assertJsonPath('items.0.message', 'Visma: Ongeldige datum')->assertJsonPath('items.0.count', 2);
        $this->getJson('/api/visma')->assertJsonPath('failed', 1)->assertJsonPath('pending', 1);
    }

    public function test_an_answer_without_id_is_never_posted_again(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->connect();
        $invoice = $this->finalInvoice();
        $this->invoiceAnswer = ['InvoiceNumber' => '1001'];

        $this->postJson('/api/visma/sync')->assertOk()->assertJsonPath('failed', 1)->assertJsonPath('status.pending', 0);
        $this->postJson('/api/visma/sync')->assertOk()->assertJsonPath('sent', 0)->assertJsonPath('failed', 0);
        $this->postJson('/api/visma/invoices/'.$invoice)->assertStatus(409)->assertJsonPath('code', 'no_id');
        $this->assertSame(1, count(array_filter($this->calls, static fn (string $call): bool => $call === 'POST /v2/customerinvoices')));
        $error = VismaInvoice::query()->value('error');
        $this->assertIsString($error);
        $this->assertStringContainsString('controleer in Visma', $error);
    }

    public function test_pause_and_parts_stop_sending(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->connect();
        $this->finalInvoice();

        $this->putJson('/api/visma/controls', ['paused' => true])->assertOk()->assertJsonPath('settings.paused', true);
        $this->postJson('/api/visma/sync')->assertStatus(409)->assertJsonPath('code', 'paused');

        $this->putJson('/api/visma/controls', ['paused' => false, 'parts' => ['invoices' => false]])->assertOk()
            ->assertJsonPath('pending', 0)->assertJsonPath('held', 1);
        $this->postJson('/api/visma/sync')->assertOk()->assertJsonPath('sent', 0);
        $this->assertNotContains('POST /v2/customerinvoices', $this->calls);
        $this->getJson('/api/visma/log')->assertOk()->assertJsonFragment(['message' => 'Verkoopfacturen doorsturen: uit']);
    }

    public function test_options_and_settings(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->connect(articles: false);

        $this->getJson('/api/visma/options')->assertOk()->assertJsonPath('articles.0.id', self::ARTICLE)->assertJsonPath('terms.0.days', 14);
        $this->putJson('/api/visma/settings', ['articles' => ['producten:21' => 'geen-guid'], 'auto_sync' => false])
            ->assertUnprocessable()->assertJsonValidationErrors('articles.producten:21');
        $this->putJson('/api/visma/settings', ['articles' => ['producten:21' => self::ARTICLE], 'terms_of_payment_id' => self::TERMS, 'auto_sync' => true])->assertOk()
            ->assertJsonPath('settings.articles.producten:21', self::ARTICLE)->assertJsonPath('settings.auto_sync', true)
            ->assertJsonPath('settings.since', now('Europe/Amsterdam')->toDateString());
    }

    public function test_settings_with_an_empty_article_list_are_saved_and_a_missing_list_is_422(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->connect(articles: false);

        $this->putJson('/api/visma/settings', ['articles' => [], 'auto_sync' => false])->assertOk()->assertJsonPath('settings.auto_sync', false);
        $this->putJson('/api/visma/settings', ['auto_sync' => false])->assertUnprocessable()->assertJsonValidationErrors('articles');
    }

    public function test_automatic_sending_after_finalizing(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->connect();
        app(VismaSettings::class)->save(['auto_sync' => true]);

        $invoice = $this->finalInvoice();

        $this->getJson('/api/visma/invoices/'.$invoice)->assertJsonPath('sent', true);
        $command = $this->artisan('visma:sync');
        $this->assertInstanceOf(PendingCommand::class, $command);
        $command->expectsOutput('Verstuurd: 0, mislukt: 0.')->assertSuccessful();
    }

    public function test_from_sandbox_to_production_the_links_with_the_test_administration_go(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->connect();
        $this->finalInvoice();
        $this->postJson('/api/visma/sync')->assertOk();
        $this->assertSame([1, 1], [DB::table('visma_invoices')->count(), DB::table('visma_customers')->count()]);
        app(VismaSettings::class)->setRefreshToken('');

        $app = ['client_id' => 'aquatech', 'environment' => 'sandbox'];
        // Another client id in the same environment keeps the links.
        $this->putJson('/api/visma/app', [...$app, 'client_id' => 'ander'])->assertOk();
        $this->assertSame(1, DB::table('visma_invoices')->count());

        $answer = $this->putJson('/api/visma/app', [...$app, 'environment' => 'production'])->assertOk()->assertJsonPath('pending', 1);
        $this->assertSame([], (array) $answer->json('settings.articles'));
        $this->assertSame('', app(VismaSettings::class)->get()['terms_of_payment_id']);
        $this->assertSame([0, 0], [DB::table('visma_invoices')->count(), DB::table('visma_customers')->count()]);

        // Nothing went to the real books yet, so back to the test environment is fine.
        $this->putJson('/api/visma/app', $app)->assertOk();
        $this->putJson('/api/visma/app', [...$app, 'environment' => 'production'])->assertOk();

        // Once the real books have invoices there is no way back: production again would send everything twice.
        $settings = app(VismaSettings::class);
        $settings->setRefreshToken('refresh-0');
        $settings->save(['articles' => ['producten:21' => self::ARTICLE], 'terms_of_payment_id' => self::TERMS]);
        $this->postJson('/api/visma/sync')->assertOk()->assertJsonPath('sent', 1);
        $settings->setRefreshToken('');
        $this->putJson('/api/visma/app', $app)->assertConflict()->assertJsonPath('code', 'production_in_use');
        $this->assertSame('production', $settings->app()['environment']);
        $this->putJson('/api/visma/app', [...$app, 'environment' => 'production', 'client_secret' => 'nieuw-12345'])->assertOk()->assertJsonPath('pending', 0);
        $this->assertSame([1, 1], [DB::table('visma_invoices')->count(), DB::table('visma_customers')->count()]);
    }

    public function test_module_off_blocks_writing(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        app(Modules::class)->update(['visma' => false]);

        $this->getJson('/api/visma')->assertOk();
        $this->postJson('/api/visma/sync')->assertStatus(409)->assertJsonPath('code', 'module_off');
    }

    private function connect(bool $articles = true): void
    {
        $settings = app(VismaSettings::class);
        $settings->saveApp(['client_id' => 'aquatech', 'environment' => 'sandbox']);
        $settings->setClientSecret('geheim-12345');
        $settings->setRefreshToken('refresh-0');
        $settings->save(['articles' => $articles ? ['producten:21' => self::ARTICLE] : [], 'terms_of_payment_id' => self::TERMS]);
    }

    private function finalInvoice(): string
    {
        $id = $this->postJson('/api/invoices', [
            'customer' => ['name' => 'Jan Tuin', 'email' => 'klant@example.com', 'address' => "Dorpsstraat 1\n8071 AA Nunspeet"],
            'lines' => [['description' => 'Sproeier', 'quantity' => '1', 'unit_price_cents' => 10000, 'vat_rate' => 21]],
        ])->assertCreated()->json('id');
        $this->assertIsString($id);
        $this->postJson('/api/invoices/'.$id.'/finalize')->assertOk();

        return $id;
    }
}
