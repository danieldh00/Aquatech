<?php

namespace Tests\Feature\Domains\Mail;

use App\Domains\Mail\GraphSetup;
use App\Domains\Settings\Settings;
use App\Models\User;
use App\Support\LocalDay;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Automatic Microsoft 365 mail setup (device code + app registration), as in the old app's mail-graph-setup.js. */
final class GraphSetupTest extends TestCase
{
    use RefreshDatabase;

    private const string ORG = '0193a1c2-7d4e-7f00-8a00-00000000b001';

    private const string GRAPH_SP = '0193a1c2-7d4e-7f00-8a00-00000000b002';

    private const string ROLE = '0193a1c2-7d4e-7f00-8a00-00000000b003';

    private const string APP_OBJECT = '0193a1c2-7d4e-7f00-8a00-00000000b004';

    private const string APP_ID = '0193a1c2-7d4e-7f00-8a00-00000000b005';

    private const string APP_SP = '0193a1c2-7d4e-7f00-8a00-00000000b006';

    /**
     * @param  array<string, mixed>  $tokenAnswer
     * @param  list<array<string, mixed>>  $existingApps
     */
    private function fakeMicrosoft(array $tokenAnswer = ['access_token' => 'admin-token'], int $tokenStatus = 200, array $existingApps = []): void
    {
        Http::fake([
            'login.microsoftonline.com/organizations/oauth2/v2.0/devicecode' => Http::response(['device_code' => 'dev-code', 'user_code' => 'ABCD-EFGH', 'verification_uri' => 'https://microsoft.com/devicelogin', 'expires_in' => 900, 'interval' => 5]),
            'login.microsoftonline.com/organizations/oauth2/v2.0/token' => Http::response($tokenAnswer, $tokenStatus),
            'graph.microsoft.com/v1.0/organization*' => Http::response(['value' => [['id' => self::ORG, 'displayName' => 'Voorbeeld BV']]]),
            'graph.microsoft.com/v1.0/servicePrincipals?*00000003-0000-0000-c000-000000000000*' => Http::response(['value' => [['id' => self::GRAPH_SP, 'appRoles' => [['id' => self::ROLE, 'value' => 'Mail.Send', 'allowedMemberTypes' => ['Application']]]]]]),
            'graph.microsoft.com/v1.0/applications?*' => Http::response(['value' => $existingApps]),
            'graph.microsoft.com/v1.0/applications/'.self::APP_OBJECT.'/addPassword' => Http::response(['secretText' => 'nieuw-geheim-123']),
            'graph.microsoft.com/v1.0/applications' => Http::response(['id' => self::APP_OBJECT, 'appId' => self::APP_ID], 201),
            'graph.microsoft.com/v1.0/servicePrincipals?*'.self::APP_ID.'*' => Http::response(['value' => []]),
            'graph.microsoft.com/v1.0/servicePrincipals/'.self::GRAPH_SP.'/appRoleAssignedTo' => Http::response(['id' => 'x'], 201),
            'graph.microsoft.com/v1.0/servicePrincipals' => Http::response(['id' => self::APP_SP], 201),
        ]);
    }

    public function test_guest_gets_401_and_staff_without_beheer_403(): void
    {
        $id = str_repeat('a', 32);
        $this->postJson('/api/admin/mail/graph-setup')->assertUnauthorized();
        $this->postJson("/api/admin/mail/graph-setup/{$id}/poll")->assertUnauthorized();

        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->postJson('/api/admin/mail/graph-setup')->assertForbidden();
        $this->postJson("/api/admin/mail/graph-setup/{$id}/poll")->assertForbidden();
        $this->deleteJson("/api/admin/mail/graph-setup/{$id}")->assertForbidden();
    }

    public function test_invalid_sender_is_422_and_unknown_id_404(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->postJson('/api/admin/mail/graph-setup', ['from' => 'Naam <a@b.nl>'])->assertUnprocessable()->assertJsonValidationErrors(['from']);
        $this->postJson('/api/admin/mail/graph-setup/NIET-GELDIG/poll')->assertNotFound();
    }

    public function test_full_setup_creates_the_app_and_stores_only_encrypted_secret(): void
    {
        $this->fakeMicrosoft();
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $login = $this->postJson('/api/admin/mail/graph-setup', ['from' => 'info@voorbeeld.nl'])->assertOk()
            ->assertJsonPath('userCode', 'ABCD-EFGH')->assertJsonPath('verificationUri', 'https://microsoft.com/devicelogin');
        $id = $login->json('id');
        $this->assertIsString($id);

        $done = $this->postJson("/api/admin/mail/graph-setup/{$id}/poll")->assertOk()
            ->assertJsonPath('status', 'done')->assertJsonPath('tenantId', self::ORG)->assertJsonPath('clientId', self::APP_ID)
            ->assertJsonPath('organization', 'Voorbeeld BV');
        $this->assertStringNotContainsString('nieuw-geheim-123', (string) $done->getContent());

        $settings = new Settings;
        $this->assertSame(self::ORG, $settings->string('mailGraphTenantId'));
        $this->assertSame(self::APP_ID, $settings->string('mailGraphClientId'));
        $this->assertSame('nieuw-geheim-123', $settings->string('mailGraphSecret'));
        $this->assertSame('info@voorbeeld.nl', $settings->string('mailSender'));
        $this->assertDatabaseMissing('settings', ['key' => 'mailGraphSecret', 'value' => json_encode('nieuw-geheim-123')]);
        $this->assertDatabaseHas('audit_log', ['event' => 'mail.graph_setup_done', 'user_id' => $admin->id]);
        // The day the secret ends is kept, and a secret typed later without a date has none (Melding: TAK-0527).
        $until = LocalDay::of(now()->addMonths(12)->toIso8601ZuluString());
        $this->getJson('/api/admin/mail')->assertOk()->assertJsonPath('secret_until', $until);
        (new Settings)->forget('mailGraphSecretUntil');
        $migration = require database_path('migrations/0672_fill_end_date_of_mail_secret.php');
        $this->assertInstanceOf(Migration::class, $migration);
        $this->assertTrue(method_exists($migration, 'up'));
        $migration->up();
        $this->getJson('/api/admin/mail')->assertOk()->assertJsonPath('secret_until', $until);
        $this->putJson('/api/admin/settings', ['mailGraphSecret' => 'ander-geheim-456'])->assertOk()->assertJsonPath('data.mailGraphSecretUntil.value', '');
        $this->putJson('/api/admin/settings', ['mailGraphSecretUntil' => 'morgen'])->assertUnprocessable();
        $this->putJson('/api/admin/settings', ['mailGraphSecretUntil' => '2028-01-31'])->assertOk()->assertJsonPath('data.mailGraphSecretUntil.value', '2028-01-31');

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://graph.microsoft.com/v1.0/applications'
            && $request['tags'] === [GraphSetup::APP_TAG] && $request['signInAudience'] === 'AzureADMyOrg'
            && data_get($request->data(), 'requiredResourceAccess.0.resourceAccess.0') === ['id' => self::ROLE, 'type' => 'Role']);
        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/appRoleAssignedTo') && $request['principalId'] === self::APP_SP);

        // The session is gone after success.
        $this->postJson("/api/admin/mail/graph-setup/{$id}/poll")->assertOk()->assertJsonPath('status', 'expired');
    }

    public function test_pending_while_not_signed_in_and_session_is_bound_to_its_user(): void
    {
        $this->fakeMicrosoft(['error' => 'authorization_pending'], 400);
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->startedId();

        $this->postJson("/api/admin/mail/graph-setup/{$id}/poll")->assertOk()->assertJsonPath('status', 'pending');

        $this->actingAs(User::factory()->admin()->create());
        $this->postJson("/api/admin/mail/graph-setup/{$id}/poll")->assertOk()->assertJsonPath('status', 'expired');
        $this->assertSame('', (new Settings)->string('mailGraphClientId'));
    }

    public function test_refused_sign_in_gives_dutch_message(): void
    {
        $this->fakeMicrosoft(['error' => 'invalid_grant', 'error_description' => 'AADSTS65001: no consent'], 400);
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->startedId();

        $this->postJson("/api/admin/mail/graph-setup/{$id}/poll")->assertOk()->assertJsonPath('status', 'denied')
            ->assertJsonPath('message', fn (string $message): bool => str_contains($message, 'AADSTS65001') && str_contains($message, 'toestemming'));
    }

    public function test_an_app_with_the_same_name_not_made_by_aquatech_is_left_alone(): void
    {
        $this->fakeMicrosoft(existingApps: [['id' => self::APP_OBJECT, 'appId' => self::APP_ID, 'tags' => []]]);
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->startedId();

        $this->postJson("/api/admin/mail/graph-setup/{$id}/poll")->assertStatus(409)->assertJsonPath('code', 'graph_setup_failed');
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'addPassword'));
        $this->assertSame('', (new Settings)->string('mailGraphSecret'));
    }

    public function test_a_sign_in_link_outside_microsoft_is_refused(): void
    {
        Http::fake([
            'login.microsoftonline.com/*' => Http::response(['device_code' => 'dev-code', 'user_code' => 'ABCD-EFGH', 'verification_uri' => 'https://evilmicrosoft.com/devicelogin', 'expires_in' => 900, 'interval' => 5]),
        ]);
        $this->actingAs(User::factory()->admin()->create());

        $this->postJson('/api/admin/mail/graph-setup')->assertStatus(422)->assertJsonPath('code', 'graph_setup_failed');
    }

    /** Melding: TAK-0580: the reason must reach the screen, so a status whose message the app shows and no proxy replaces. */
    public function test_an_unreachable_microsoft_gives_its_reason_for_mail_and_for_signing_in(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 7'));
        $this->actingAs(User::factory()->admin()->create());

        foreach (['/api/admin/mail/graph-setup', '/api/admin/microsoft-login/setup'] as $path) {
            $this->postJson($path)->assertStatus(422)
                ->assertExactJson(['code' => 'graph_setup_failed', 'message' => __('mail.graph_setup.unreachable')]);
        }
    }

    public function test_cancel_removes_the_session(): void
    {
        $this->fakeMicrosoft();
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->startedId();

        $this->deleteJson("/api/admin/mail/graph-setup/{$id}")->assertOk();
        $this->postJson("/api/admin/mail/graph-setup/{$id}/poll")->assertOk()->assertJsonPath('status', 'expired');
    }

    public function test_the_app_for_signing_in_gets_only_sign_in_rights_and_its_own_settings(): void
    {
        $this->fakeMicrosoft();
        Http::fake(['graph.microsoft.com/v1.0/oauth2PermissionGrants' => Http::response(['id' => 'x'], 201)]);
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        (new Settings)->set('microsoftLoginTrustMfa', true); // of an earlier tenant
        $id = $this->postJson('/api/admin/microsoft-login/setup')->assertOk()->json('id');
        $this->assertIsString($id);

        // A sign-in for this purpose never sets up the mail.
        $this->postJson("/api/admin/mail/graph-setup/{$id}/poll")->assertOk()->assertJsonPath('status', 'expired');

        $done = $this->postJson("/api/admin/microsoft-login/setup/{$id}/poll")->assertOk()->assertJsonPath('status', 'done');
        $this->assertStringNotContainsString('nieuw-geheim-123', (string) $done->getContent());
        $settings = new Settings;
        $this->assertSame([self::ORG, self::APP_ID, 'nieuw-geheim-123'], [$settings->string('microsoftLoginTenantId'), $settings->string('microsoftLoginClientId'), $settings->string('microsoftLoginSecret')]);
        $this->assertSame('', $settings->string('mailGraphSecret'));
        $this->assertFalse($settings->bool('microsoftLoginTrustMfa'));
        $this->assertDatabaseMissing('settings', ['key' => 'microsoftLoginSecret', 'value' => json_encode('nieuw-geheim-123')]);
        $this->assertDatabaseHas('audit_log', ['event' => 'auth.microsoft_setup_done', 'user_id' => $admin->id]);
        $this->getJson('/api/admin/microsoft-login')->assertOk()->assertJsonPath('configured', true)
            ->assertJsonPath('redirect_uri', rtrim(config()->string('app.url'), '/').'/app/microsoft')
            ->assertJsonPath('secret_until', LocalDay::of(now()->addMonths(12)->toIso8601ZuluString()));

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://graph.microsoft.com/v1.0/applications'
            && $request['signInAudience'] === 'AzureADMyOrg' && $request['tags'] === [GraphSetup::SIGN_IN_APP_TAG]
            && array_column((array) data_get($request->data(), 'requiredResourceAccess.0.resourceAccess'), 'type') === ['Scope', 'Scope']
            && array_column((array) data_get($request->data(), 'optionalClaims.idToken'), 'name') === ['amr', 'acct']);
        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/oauth2PermissionGrants') && $request['scope'] === 'openid profile' && $request['consentType'] === 'AllPrincipals');
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'appRoleAssignedTo'));
        // A secret typed by hand without a date has none.
        $this->putJson('/api/admin/settings', ['microsoftLoginSecret' => 'ander-geheim-456'])->assertOk()->assertJsonPath('data.microsoftLoginSecretUntil.value', '');
    }

    public function test_a_second_server_of_the_organisation_keeps_the_address_of_the_first(): void
    {
        $this->fakeMicrosoft(existingApps: [['id' => self::APP_OBJECT, 'appId' => self::APP_ID, 'tags' => [GraphSetup::SIGN_IN_APP_TAG], 'web' => ['redirectUris' => ['https://eerste.example.test/app/microsoft']]]]);
        Http::fake([
            'graph.microsoft.com/v1.0/applications/'.self::APP_OBJECT => Http::response(null, 204),
            'graph.microsoft.com/v1.0/oauth2PermissionGrants' => Http::response(['error' => ['message' => 'Permission entry already exists.']], 409),
        ]);
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->postJson('/api/admin/microsoft-login/setup')->assertOk()->json('id');
        $this->assertIsString($id);
        $this->postJson("/api/admin/microsoft-login/setup/{$id}/poll")->assertOk()->assertJsonPath('status', 'done');

        Http::assertSent(fn (Request $request): bool => $request->method() === 'PATCH'
            && data_get($request->data(), 'web.redirectUris') === ['https://eerste.example.test/app/microsoft', rtrim(config()->string('app.url'), '/').'/app/microsoft']);
    }

    public function test_only_an_administrator_sets_up_signing_in(): void
    {
        $id = str_repeat('a', 32);
        $this->getJson('/api/admin/microsoft-login')->assertUnauthorized();
        $this->postJson('/api/admin/microsoft-login/setup')->assertUnauthorized();
        $this->postJson("/api/admin/microsoft-login/setup/{$id}/poll")->assertUnauthorized();
        $this->deleteJson("/api/admin/microsoft-login/setup/{$id}")->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->getJson('/api/admin/microsoft-login')->assertForbidden();
        $this->actingAs(User::factory()->staff()->create());
        $this->getJson('/api/admin/microsoft-login')->assertOk()->assertJsonPath('configured', false);
        $this->postJson('/api/admin/microsoft-login/setup')->assertForbidden();
        $this->postJson("/api/admin/microsoft-login/setup/{$id}/poll")->assertForbidden();
        $this->deleteJson("/api/admin/microsoft-login/setup/{$id}")->assertForbidden();
        $this->putJson('/api/admin/settings', ['microsoftLoginTenantId' => self::ORG])->assertUnprocessable()->assertJsonValidationErrors(['microsoftLoginTenantId']);
        $this->actingAs(User::factory()->admin()->create());
        $this->postJson('/api/admin/microsoft-login/setup/NIET-GELDIG/poll')->assertNotFound();
        // A setup belongs to the administrator who started it.
        $this->fakeMicrosoft();
        $started = $this->postJson('/api/admin/microsoft-login/setup')->assertOk()->json('id');
        $this->assertIsString($started);
        $this->actingAs(User::factory()->admin()->create());
        $this->postJson("/api/admin/microsoft-login/setup/{$started}/poll")->assertOk()->assertJsonPath('status', 'expired');
        // A domain name is not enough: the tenant in the answer of Microsoft is compared with this value.
        $this->putJson('/api/admin/settings', ['microsoftLoginTenantId' => 'voorbeeld.nl'])->assertUnprocessable();
    }

    private function startedId(): string
    {
        $id = $this->postJson('/api/admin/mail/graph-setup')->assertOk()->json('id');
        $this->assertIsString($id);

        return $id;
    }

    public function test_the_app_of_the_aanvragen_only_gets_a_new_secret(): void
    {
        $this->fakeMicrosoft(existingApps: [['id' => self::APP_OBJECT, 'appId' => self::APP_ID, 'tags' => [GraphSetup::INQUIRIES_APP_TAG]]]);
        $this->actingAs(User::factory()->withRole('installateur')->create())->postJson('/api/admin/inquiry-mail/setup')->assertForbidden();
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->postJson('/api/admin/inquiry-mail/setup')->assertOk()->json('id');
        $this->assertIsString($id);
        // The session of one setup does not work for another.
        $this->postJson("/api/admin/mail/graph-setup/{$id}/poll")->assertOk()->assertJsonPath('status', 'expired');
        $answer = $this->postJson("/api/admin/inquiry-mail/setup/{$id}/poll")->assertOk()->assertJsonPath('status', 'done');
        $this->assertStringNotContainsString('nieuw-geheim-123', (string) $answer->getContent());

        $settings = new Settings;
        $this->assertSame([self::ORG, self::APP_ID, 'nieuw-geheim-123', ''], [$settings->string('inquiryMailTenantId'), $settings->string('inquiryMailClientId'), $settings->string('inquiryMailSecret'), $settings->string('mailGraphSecret')]);
        // A permission given here would open every mailbox, and a new app would not be limited by Exchange.
        Http::assertNotSent(static fn (Request $request): bool => $request->method() === 'POST' && preg_match('#/(applications|servicePrincipals|appRoleAssignedTo|oauth2PermissionGrants)$#', $request->url()) === 1);
    }

    public function test_without_the_app_of_the_aanvragen_the_script_is_named(): void
    {
        $this->fakeMicrosoft();
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->postJson('/api/admin/inquiry-mail/setup')->assertOk()->json('id');
        $this->assertIsString($id);
        $message = $this->postJson("/api/admin/inquiry-mail/setup/{$id}/poll")->assertConflict()->json('message');
        $this->assertIsString($message);
        $this->assertStringContainsString('AquaTech-Aanvraag-postvakken.ps1', $message);
    }
}
