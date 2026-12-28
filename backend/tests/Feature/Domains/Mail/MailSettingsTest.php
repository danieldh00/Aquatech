<?php

namespace Tests\Feature\Domains\Mail;

use App\Domains\Mail\GraphTokenProvider;
use App\Domains\Mail\TestMail;
use App\Domains\Settings\Settings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Mail settings in Beheer > Instellingen (ADR 0047): status, test mail, and Graph using them before the environment. */
final class MailSettingsTest extends TestCase
{
    use RefreshDatabase;

    private const string TENANT = '0193a1c2-7d4e-7f00-8a00-00000000a001';

    private const string CLIENT = '0193a1c2-7d4e-7f00-8a00-00000000a002';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.microsoft_graph.tenant_id' => '',
            'services.microsoft_graph.client_id' => '',
            'services.microsoft_graph.client_secret' => '',
            'mail.from.address' => 'hello@example.com',
        ]);
    }

    public function test_guest_gets_401_and_staff_without_beheer_403(): void
    {
        $this->getJson('/api/admin/mail')->assertUnauthorized();
        $this->postJson('/api/admin/mail/test')->assertUnauthorized();

        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->getJson('/api/admin/mail')->assertForbidden();
        $this->postJson('/api/admin/mail/test')->assertForbidden();
    }

    public function test_without_settings_nothing_is_configured_and_no_test_mail_goes_out(): void
    {
        Mail::fake();
        $this->actingAs(User::factory()->admin()->create());

        $this->getJson('/api/admin/mail')->assertOk()->assertExactJson(['source' => 'none', 'secret_until' => null, 'delivery' => 'log', 'import' => null]);
        $this->postJson('/api/admin/mail/test')->assertStatus(409)->assertJsonPath('code', 'mail_not_configured');
        Mail::assertNothingQueued();
    }

    public function test_environment_counts_when_the_settings_are_incomplete(): void
    {
        config([
            'services.microsoft_graph.tenant_id' => 'example.onmicrosoft.com',
            'services.microsoft_graph.client_id' => self::CLIENT,
            'services.microsoft_graph.client_secret' => 'env-secret',
            'mail.from.address' => 'hub@example.test',
        ]);
        $this->storeSettings(['mailGraphTenantId' => self::TENANT]);
        $this->actingAs(User::factory()->admin()->create());

        $this->getJson('/api/admin/mail')->assertOk()->assertExactJson(['source' => 'environment', 'secret_until' => null, 'delivery' => 'log', 'import' => null]);
    }

    public function test_test_mail_goes_only_to_the_own_address(): void
    {
        Mail::fake();
        $this->storeComplete();
        $admin = User::factory()->admin()->create(['email' => 'beheer@example.test']);
        $this->actingAs($admin);

        $this->getJson('/api/admin/mail')->assertOk()->assertExactJson(['source' => 'settings', 'secret_until' => null, 'delivery' => 'log', 'import' => null]);
        $this->postJson('/api/admin/mail/test', ['to' => 'iemand@anders.test'])->assertStatus(202)
            ->assertJsonPath('source', 'settings');

        Mail::assertQueued(TestMail::class, fn (TestMail $mail): bool => $mail->hasTo('beheer@example.test') && ! $mail->hasTo('iemand@anders.test'));
        $this->assertDatabaseHas('audit_log', ['event' => 'mail.test_sent', 'user_id' => $admin->id]);
    }

    public function test_settings_are_validated(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->putJson('/api/admin/settings', ['mailGraphClientId' => 'geen-guid', 'mailSender' => 'Naam <a@b.nl>', 'mailGraphTenantId' => 'drop table'])
            ->assertUnprocessable()->assertJsonValidationErrors(['mailGraphClientId', 'mailSender', 'mailGraphTenantId']);
        $this->putJson('/api/admin/settings', ['mailGraphClientId' => self::CLIENT, 'mailSender' => 'info@example.nl', 'mailGraphTenantId' => 'example.onmicrosoft.com'])
            ->assertOk()->assertJsonPath('data.mailGraphClientId.value', self::CLIENT)->assertJsonPath('data.mailGraphClientId.type', 'text');
        $this->putJson('/api/admin/settings', ['mailSender' => ''])->assertOk()->assertJsonPath('data.mailSender.set', false);
        $this->getJson('/api/admin/settings')->assertJsonPath('data.mailGraphSecret.value', null);
    }

    public function test_graph_uses_the_settings_before_the_environment(): void
    {
        config([
            'mail.default' => 'graph',
            'services.microsoft_graph.tenant_id' => 'env-tenant.example',
            'services.microsoft_graph.client_id' => '0193a1c2-7d4e-7f00-8a00-00000000ffff',
            'services.microsoft_graph.client_secret' => 'env-secret',
            'mail.from.address' => 'env@example.test',
        ]);
        $this->app->forgetInstance(GraphTokenProvider::class);
        $this->storeComplete();
        Http::fake([
            'login.microsoftonline.com/*' => Http::response(['access_token' => 'tok', 'expires_in' => 3599]),
            'graph.microsoft.com/*' => Http::response('', 202),
        ]);

        Mail::to('ontvanger@example.test')->send(new TestMail);

        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/'.self::TENANT.'/oauth2/v2.0/token')
            && $request['client_id'] === self::CLIENT && $request['client_secret'] === 'instellingen-geheim');
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://graph.microsoft.com/v1.0/users/info%40example.nl/sendMail');
    }

    public function test_a_changed_secret_fetches_a_new_token(): void
    {
        config(['mail.default' => 'graph']);
        $this->app->forgetInstance(GraphTokenProvider::class);
        $this->storeComplete();
        Http::fake([
            'login.microsoftonline.com/*' => Http::response(['access_token' => 'tok', 'expires_in' => 3599]),
            'graph.microsoft.com/*' => Http::response('', 202),
        ]);

        Mail::to('ontvanger@example.test')->send(new TestMail);
        $this->storeSettings(['mailGraphSecret' => 'nieuw-geheim-123']);
        Mail::to('ontvanger@example.test')->send(new TestMail);

        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'oauth2') && $request['client_secret'] === 'nieuw-geheim-123');
        Http::assertSentCount(4);
    }

    private function storeComplete(): void
    {
        $this->storeSettings([
            'mailGraphTenantId' => self::TENANT,
            'mailGraphClientId' => self::CLIENT,
            'mailSender' => 'info@example.nl',
            'mailGraphSecret' => 'instellingen-geheim',
        ]);
    }

    /**
     * @param  array<string, string>  $values
     */
    private function storeSettings(array $values): void
    {
        $settings = new Settings;
        foreach ($values as $key => $value) {
            $settings->set($key, $value);
        }
        $this->assertGreaterThan(0, DB::table('settings')->count());
    }
}
