<?php

namespace Tests\Feature\Domains\Mail;

use App\Domains\Mail\GraphTokenProvider;
use App\Domains\Mail\TestMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

final class GraphTransportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'mail.default' => 'graph',
            'mail.from.address' => 'hub@example.test',
            'services.microsoft_graph.tenant_id' => 'tenant-1',
            'services.microsoft_graph.client_id' => 'client-1',
            'services.microsoft_graph.client_secret' => 'secret-1',
        ]);
        $this->app->forgetInstance(GraphTokenProvider::class);
    }

    public function test_sends_through_graph_as_the_sender_mailbox_and_reuses_the_token(): void
    {
        Http::fake([
            'login.microsoftonline.com/*' => Http::response(['access_token' => 'tok', 'expires_in' => 3599]),
            'graph.microsoft.com/*' => Http::response('', 202),
        ]);

        Mail::to('eigenaar@example.test')->send(new TestMail);
        Mail::to('eigenaar@example.test')->send(new TestMail);

        Http::assertSentCount(3);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/tenant-1/oauth2/v2.0/token')
            && $r['grant_type'] === 'client_credentials'
            && $r['scope'] === 'https://graph.microsoft.com/.default');
        Http::assertSent(fn (Request $r) => $r->url() === 'https://graph.microsoft.com/v1.0/users/hub%40example.test/sendMail'
            && $r->hasHeader('Authorization', 'Bearer tok')
            && data_get($r->data(), 'message.subject') === 'AquaTech Hub: testmail'
            && data_get($r->data(), 'message.body.contentType') === 'HTML'
            && data_get($r->data(), 'message.toRecipients.0.emailAddress.address') === 'eigenaar@example.test');
    }

    public function test_a_graph_error_fails_the_send_so_the_queue_retries(): void
    {
        Http::fake([
            'login.microsoftonline.com/*' => Http::response(['access_token' => 'tok', 'expires_in' => 3599]),
            'graph.microsoft.com/*' => Http::response(['error' => ['code' => 'ErrorAccessDenied']], 403),
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('HTTP 403 (ErrorAccessDenied)');

        Mail::to('eigenaar@example.test')->send(new TestMail);
    }

    public function test_a_mail_that_is_too_large_says_so(): void
    {
        Http::fake([
            'login.microsoftonline.com/*' => Http::response(['access_token' => 'tok', 'expires_in' => 3599]),
            'graph.microsoft.com/*' => Http::response('', 413),
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('de mail met bijlagen is te groot');

        Mail::to('eigenaar@example.test')->send(new TestMail);
    }

    public function test_a_rejected_token_is_fetched_again_on_the_next_send(): void
    {
        Http::fake([
            'login.microsoftonline.com/*' => Http::response(['access_token' => 'tok', 'expires_in' => 3599]),
            'graph.microsoft.com/*' => Http::sequence()->push('', 401)->push('', 202),
        ]);

        try {
            Mail::to('eigenaar@example.test')->send(new TestMail);
        } catch (RuntimeException) {
            // expected: first send is rejected
        }
        Mail::to('eigenaar@example.test')->send(new TestMail);

        Http::assertSentCount(4);
    }

    public function test_a_failed_token_request_does_not_leak_the_response_body(): void
    {
        Http::fake(['login.microsoftonline.com/*' => Http::response(['error_description' => 'client secret secret-1 is wrong'], 401)]);

        try {
            Mail::to('eigenaar@example.test')->send(new TestMail);
            $this->fail('Expected an exception.');
        } catch (RuntimeException $e) {
            $this->assertStringNotContainsString('secret-1', $e->getMessage());
            $this->assertStringContainsString('HTTP 401', $e->getMessage());
        }
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'graph.microsoft.com'));
    }

    public function test_refuses_the_placeholder_sender(): void
    {
        config(['mail.from.address' => 'hello@example.com']);
        Http::fake();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('MAIL_FROM_ADDRESS');

        try {
            Mail::to('eigenaar@example.test')->send(new TestMail);
        } finally {
            Http::assertNothingSent();
        }
    }

    public function test_refuses_to_send_without_configuration(): void
    {
        config(['services.microsoft_graph.client_secret' => '']);
        $this->app->forgetInstance(GraphTokenProvider::class);
        Http::fake();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('not configured');

        Mail::to('eigenaar@example.test')->send(new TestMail);
    }
}
