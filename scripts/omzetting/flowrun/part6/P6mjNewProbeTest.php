<?php

namespace Tests\Feature;

use App\Domains\Invoices\Visma\VismaSettings;
use App\Domains\Settings\Settings;
use App\Domains\Webshop\Orders\SettingsPayments;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Support\FakesPdok;
use Tests\TestCase;

/**
 * Part 6 (mail jobs + integrations) probe of the NEW app: records what is sent to mocked Visma/Mollie and what happens
 * to a quote/invoice send without a mail server. Writes /tmp/flowrun/p6mj-new.json. Sandbox only; run by p6mj-run-new.sh.
 */
final class P6mjNewProbeTest extends TestCase
{
    use FakesPdok, RefreshDatabase;

    private const string ART = '11111111-1111-1111-1111-111111111111';

    /** @var array<string, mixed> */
    private static array $out = [];

    /** @var list<array{method: string, url: string, body: mixed, headers: array<string, string>}> */
    private array $calls = [];

    private function save(string $key, mixed $value): void
    {
        self::$out[$key] = $value;
        file_put_contents('/tmp/flowrun/p6mj-new.json', json_encode(self::$out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        if (is_file('/tmp/flowrun/p6mj-new.json') === false) {
            $this->fail('no file');
        }
    }

    private function record(Request $request): void
    {
        $this->calls[] = ['method' => $request->method(), 'url' => preg_replace('/^https:\/\/[^\/]+/', '', $request->url()), 'body' => $request->data(), 'headers' => array_filter([
            'Idempotency-Key' => $request->header('Idempotency-Key')[0] ?? null,
            'Authorization' => isset($request->header('Authorization')[0]) ? preg_replace('/\S{6}$/', '******', $request->header('Authorization')[0]) : null,
        ])];
    }

    private function finalInvoice(): string
    {
        $id = $this->postJson('/api/invoices', [
            'customer' => ['name' => 'Jan Tuin', 'email' => 'klant@example.com', 'address' => "Dorpsstraat 1\n8071 AA Nunspeet"],
            'lines' => [['description' => 'Sproeier', 'quantity' => '1', 'unit_price_cents' => 10000, 'vat_rate' => 21]],
        ])->assertCreated()->json('id');
        $this->postJson('/api/invoices/'.$id.'/finalize')->assertOk();

        return $id;
    }

    public function test_send_without_mail_server(): void
    {
        $this->fakePdok();
        Mail::fake();
        config(['services.microsoft_graph.tenant_id' => '', 'services.microsoft_graph.client_id' => '', 'services.microsoft_graph.client_secret' => '']);
        app(Settings::class)->set('appPublicUrl', 'https://aquatech.test/');
        $this->actingAs(User::factory()->admin()->create());
        $quote = $this->postJson('/api/quotes', ['title' => 'P6', 'customer' => ['name' => 'Jan Tuin', 'email' => 'klant@example.com', 'address' => "Hoofdstraat 1\n8071 AB Nunspeet"],
            'lines' => [['description' => 'Sproeier', 'quantity' => '2', 'unit' => 'st', 'unit_price_cents' => 1250, 'vat_rate' => 21, 'section' => 'materiaal']]])->assertCreated()->json('id');
        $send = $this->postJson('/api/quotes/'.$quote.'/send', ['to' => 'klant@example.com']);
        $status = $this->getJson('/api/quotes/'.$quote)->json('status');
        $invoice = $this->finalInvoice();
        $inv = $this->postJson('/api/invoices/'.$invoice.'/send', ['to' => 'klant@example.com']);
        $this->save('nomail', ['quote_send' => $send->status(), 'quote_status_after' => $status, 'quote_body' => $send->json('message'), 'invoice_send' => $inv->status(),
            'invoice_sent_at' => $this->getJson('/api/invoices/'.$invoice)->json('sent_at'), 'mails_queued' => count(Mail::queued(\App\Domains\Quotes\QuoteMail::class))]);
        $this->assertTrue(true);
    }

    public function test_visma_payloads(): void
    {
        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            $this->record($request);
            $url = $request->url();
            if (str_ends_with($url, '/connect/token')) {
                return Http::response(['access_token' => 'access-1', 'refresh_token' => 'refresh-1', 'expires_in' => 3600, 'scope' => 'ea:api offline_access ea:sales']);
            }
            if (str_contains($url, '/customers?')) {
                return Http::response(['Data' => [], 'Meta' => ['TotalNumberOfPages' => 1]]);
            }
            if (str_ends_with($url, '/customers')) {
                return Http::response(['Id' => 'cust-1'], 201);
            }
            if (str_ends_with($url, '/customerinvoices')) {
                return Http::response(['Id' => 'inv-'.count($this->calls), 'InvoiceNumber' => '501'], 201);
            }

            return Http::response(['Message' => 'onbekend'], 404);
        });
        $this->actingAs(User::factory()->admin()->create());
        $settings = app(VismaSettings::class);
        $settings->saveApp(['client_id' => 'aquatech', 'environment' => 'sandbox']);
        $settings->setClientSecret('geheim-12345');
        $settings->setRefreshToken('refresh-0');
        $settings->save(['articles' => ['producten:21' => self::ART], 'terms_of_payment_id' => '33333333-3333-3333-3333-333333333333']);
        $invoice = $this->finalInvoice();
        $sync = $this->postJson('/api/visma/sync');
        $credit = $this->postJson('/api/invoices/'.$invoice.'/credit')->json('id');
        $this->postJson('/api/invoices/'.$credit.'/finalize')->assertOk();
        $creditSync = $this->postJson('/api/visma/invoices/'.$credit);
        // log entries after the sync
        $log = $this->getJson('/api/visma/log')->json('items');
        // settings round trip with an empty article map (O515)
        $empty = $this->putJson('/api/visma/settings', ['articles' => [], 'terms_of_payment_id' => null, 'auto_sync' => false, 'since' => null]);
        $this->save('visma', ['sync' => $sync->json(), 'creditSync' => [$creditSync->status(), $creditSync->json('sent')], 'calls' => array_values(array_filter($this->calls, static fn (array $call): bool => str_contains($call['url'], 'customer'))),
            'log' => array_map(static fn (array $item): array => ['kind' => $item['kind'] ?? null, 'message' => $item['message'] ?? null], $log ?? []), 'emptyArticles' => $empty->status()]);
        $this->assertTrue(true);
    }

    public function test_mollie_invoice_payment(): void
    {
        Http::preventStrayRequests();
        app(Settings::class)->set(SettingsPayments::KEY_SETTING, 'test_abcdefghijklmnopqrstuvwxyz1234');
        app(Settings::class)->set('appPublicUrl', 'https://aquatech.test/');
        Http::fake(function (Request $request) {
            $this->record($request);
            if ($request->method() === 'POST' && str_ends_with($request->url(), '/v2/payments')) {
                return Http::response(['id' => 'tr_abc12345', 'status' => 'open', 'mode' => 'test', 'amount' => ['currency' => 'EUR', 'value' => '121.00'], '_links' => ['checkout' => ['href' => 'https://mollie.test/checkout/tr_abc12345']], 'metadata' => $request->data()['metadata'] ?? []], 201);
            }
            if ($request->method() === 'GET' && str_contains($request->url(), '/v2/payments/tr_abc12345')) {
                $meta = collect($this->calls)->first(fn (array $call): bool => $call['method'] === 'POST')['body']['metadata'] ?? [];

                return Http::response(['id' => 'tr_abc12345', 'status' => 'paid', 'method' => 'ideal', 'mode' => 'test', 'paidAt' => '2026-12-16T10:00:00+00:00', 'amount' => ['currency' => 'EUR', 'value' => '121.00'], 'metadata' => $meta], 200);
            }

            return Http::response(['detail' => 'onbekend'], 404);
        });
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->finalInvoice();
        $text = $this->getJson('/api/invoices/'.$id.'/mail')->json('text');
        preg_match('#(/api/public/invoices/[^\s]+)#', (string) $text, $match);
        $link = $this->get($match[1]);
        $hook = $this->post('/api/public/invoices/'.$id.'/payments', ['id' => 'tr_abc12345']);
        $after = $this->getJson('/api/invoices/'.$id);
        $this->save('mollie', ['link' => [$link->status(), $link->headers->get('Location')], 'hook' => $hook->status(), 'status_after' => $after->json('status'), 'paid_via' => $after->json('paid_via'), 'calls' => $this->calls]);
        $this->assertTrue(true);
    }
}
