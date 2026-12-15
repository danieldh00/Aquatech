<?php

namespace Tests\Feature\Domains\Mail;

use App\Domains\Mail\GraphTokenProvider;
use App\Domains\Mail\TestMail;
use App\Domains\Settings\Settings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * The server environment says MAIL_MAILER=log (the default), but the Graph settings of the organisation are filled
 * in: the mail must go through Graph. The test stack (MAIL_SETTINGS_WIN=0) keeps logging.
 */
final class MailerSwitchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['mail.default' => 'log', 'mail.settings_win' => true, 'mail.from.address' => 'kantoor@example.test']);
        $this->app->forgetInstance(GraphTokenProvider::class);
    }

    private function fillInSettings(): void
    {
        $settings = new Settings;
        $settings->set('mailGraphTenantId', 'tenant-1');
        $settings->set('mailGraphClientId', 'client-1');
        $settings->set('mailGraphSecret', 'secret-1');
        $settings->set('mailSender', 'info@voorbeeld.nl');
    }

    private function fakeGraph(): void
    {
        Http::fake([
            'login.microsoftonline.com/*' => Http::response(['access_token' => 'tok', 'expires_in' => 3599]),
            'graph.microsoft.com/*' => Http::response('', 202),
        ]);
    }

    public function test_settings_win_over_the_log_mailer(): void
    {
        $this->fakeGraph();
        $this->fillInSettings();

        Mail::to('eigenaar@example.test')->send(new TestMail);

        Http::assertSent(fn (Request $r) => $r->url() === 'https://graph.microsoft.com/v1.0/users/info%40voorbeeld.nl/sendMail');
    }

    public function test_without_settings_the_log_mailer_sends_nothing(): void
    {
        $this->fakeGraph();

        Mail::to('eigenaar@example.test')->send(new TestMail);

        Http::assertNothingSent();
    }

    public function test_the_test_stack_never_sends_even_with_settings(): void
    {
        $this->fakeGraph();
        $this->fillInSettings();
        config(['mail.settings_win' => false]);

        Mail::to('eigenaar@example.test')->send(new TestMail);

        Http::assertNothingSent();
    }

    public function test_status_says_where_mail_goes(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->getJson('/api/admin/mail')->assertOk()->assertJsonPath('delivery', 'log');

        $this->fillInSettings();
        $this->getJson('/api/admin/mail')->assertOk()->assertJsonPath('delivery', 'graph');
    }
}
