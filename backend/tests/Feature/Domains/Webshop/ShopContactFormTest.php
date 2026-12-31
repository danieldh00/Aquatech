<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Settings\Settings;
use App\Domains\Webshop\Contact\ContactMail;
use App\Domains\Webshop\Contact\ContactSubjects;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * The contact form of the shop, moved from the old storefront to Laravel (Melding: TAK-0184): POST /contact/. Each case
 * is the outcome of the old handler (storefront.js with contact.js and api-contact.js): the order of the checks, the
 * texts of the errors, the status codes and the redirect after a sent message.
 */
final class ShopContactFormTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['inertia.ssr.url' => 'http://ssr.test:13714', 'inertia.ssr.ensure_bundle_exists' => false, 'inertia.ssr.enabled' => true]);
        Http::fake(['ssr.test:13714/*' => fn (ClientRequest $request) => Http::response(['head' => ['<title>Contact</title>'], 'body' => '<body>'.json_encode(data_get($request->data(), 'props.model.page')).'</body>'])]);
        $settings = app(Settings::class);
        $settings->set('modules', ['webshop' => true]);
        $settings->set('quoteProfile', ['companyName' => 'AquaTech Service', 'email' => 'info@aquatech.example']);
        $settings->set('mailGraphTenantId', 'tuin.example');
        $settings->set('mailGraphClientId', '0193a1c2-7d4e-7f00-8a00-00000000c009');
        $settings->set('mailSender', 'winkel@example.nl');
        $settings->set('mailGraphSecret', 'geheim-van-graph');
    }

    /**
     * The form as nginx passes it.
     *
     * @param  array<string, string>  $form
     * @param  array<string, string>  $server
     * @return TestResponse<Response>
     */
    private function send(array $form, array $server = [], string $uri = '/contact/'): TestResponse
    {
        $body = http_build_query($form);
        $server = [
            'REQUEST_METHOD' => 'POST', 'REQUEST_URI' => $uri, 'QUERY_STRING' => '',
            'SERVER_NAME' => 'localhost', 'HTTP_HOST' => 'localhost', 'REMOTE_ADDR' => '203.0.113.9',
            'CONTENT_TYPE' => 'application/x-www-form-urlencoded', 'HTTP_SEC_FETCH_SITE' => 'same-origin',
            ...$server,
        ];

        return TestResponse::fromBaseResponse($this->app->handle(new Request([], $form, [], [], [], $server, $body)));
    }

    /**
     * A complete message, opened ten seconds ago.
     *
     * @param  array<string, string>  $extra
     * @return array<string, string>
     */
    private static function message(array $extra = []): array
    {
        return [
            'name' => '  Jan   Tuin ', 'email' => 'Jan@Example.NL', 'phone' => '', 'orderNumber' => '', 'subject' => 'product',
            'message' => "Hebben jullie\r\ndruppelslang?", 'website' => '', 'opened' => (string) ((int) floor(microtime(true) * 1000) - 10000),
            ...$extra,
        ];
    }

    public function test_the_page_offers_exactly_the_subjects_that_the_form_takes(): void
    {
        // The kind of another site is no subject here (Melding: TAK-0622).
        $this->send(self::message(['subject' => 'aanvraag']))->assertStatus(422)->assertSee('"key":"anders"', false)->assertDontSee('"key":"aanvraag"', false);
        $this->assertSame(['bestelling', 'product', 'advies', 'retour', 'anders'], array_keys(ContactSubjects::ALL));
    }

    public function test_a_message_is_sent_and_goes_back_with_verstuurd(): void
    {
        $this->send(self::message())->assertStatus(303)->assertHeader('Location', './?verstuurd=1');
        Mail::assertQueued(ContactMail::class, fn (ContactMail $mail): bool => $mail->senderName === 'Jan Tuin' && $mail->senderEmail === 'jan@example.nl' && $mail->messageText === "Hebben jullie\ndruppelslang?");
        // The test address answers the same.
        $this->send(self::message(), [], '/test/contact/')->assertStatus(303)->assertHeader('Location', './?verstuurd=1');
    }

    public function test_errors_draw_the_page_again_with_the_values_in_the_storefront_order(): void
    {
        // The hidden field: pretend it worked, send nothing.
        $this->send(self::message(['website' => 'x']), ['REMOTE_ADDR' => '203.0.113.21'])->assertStatus(303)->assertHeader('Location', './?verstuurd=1');
        // Too fast goes before a wrong field, a wrong field before the API.
        $this->send(self::message(['opened' => (string) ((int) floor(microtime(true) * 1000)), 'name' => '']), ['REMOTE_ADDR' => '203.0.113.22'])
            ->assertStatus(422)->assertSee('Het formulier is te snel verstuurd.', false)->assertSee('"email":"jan@example.nl"', false)->assertHeader('Cache-Control', 'no-store, private');
        $this->send(self::message(['opened' => 'later']), ['REMOTE_ADDR' => '203.0.113.23'])->assertStatus(422)->assertSee('te snel', false);
        $this->send(self::message(['name' => '']), ['REMOTE_ADDR' => '203.0.113.24'])->assertStatus(422)->assertSee('Vul je naam in.', false);
        $this->send(self::message(['email' => 'jan@tuin']), ['REMOTE_ADDR' => '203.0.113.25'])->assertStatus(422)->assertSee('Vul een geldig e-mailadres in.', false);
        $this->send(self::message(['subject' => 'onbekend']), ['REMOTE_ADDR' => '203.0.113.26'])->assertStatus(422)->assertSee('Kies een onderwerp.', false);
        $this->send(self::message(['message' => 'kort']), ['REMOTE_ADDR' => '203.0.113.27'])->assertStatus(422)->assertSee('Schrijf je vraag in minstens 10 tekens.', false)->assertSee('"kind":"contact"', false);
        Mail::assertNothingQueued();
    }

    public function test_another_site_is_refused_and_the_form_is_limited_per_hour(): void
    {
        $this->send(self::message(), ['HTTP_SEC_FETCH_SITE' => 'cross-site'])->assertForbidden()->assertSeeText('Verzoek van een andere site geweigerd.');
        $this->send(['message' => str_repeat('x', 13000)])->assertStatus(413);
        for ($i = 0; $i < 5; $i++) {
            $this->send(self::message(['name' => '']))->assertStatus(422);
        }
        $this->send(self::message())->assertStatus(429)->assertJsonPath('error', 'rate_limited');
        Mail::assertNothingQueued();
    }

    public function test_without_mail_the_message_is_still_kept(): void
    {
        app(Settings::class)->set('quoteProfile', ['companyName' => 'AquaTech Service', 'email' => '']);
        $this->send(self::message())->assertStatus(303)->assertHeader('Location', './?verstuurd=1');
        Mail::assertNothingQueued();
        $this->assertDatabaseCount('inquiries', 1);
    }
}
