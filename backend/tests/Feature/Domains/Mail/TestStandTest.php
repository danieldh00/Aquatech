<?php

namespace Tests\Feature\Domains\Mail;

use App\Domains\Mail\TestMail;
use App\Domains\Settings\Settings;
use App\Domains\Webshop\Orders\OrderCancelledMail;
use App\Models\User;
use App\Support\TestStand;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Test stand (ADR 0185, Melding: TAK-0580): mail that a person sends with a button goes out through the queue, everything the
 * system sends by itself stays in the log, and Mollie only gets a test key.
 */
final class TestStandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'mail.default' => 'log', 'mail.settings_win' => false, 'queue.default' => 'database',
            'app.test_stand.on' => true, 'app.test_stand.mail_to' => 'tester@example.test',
        ]);
        TestStand::register();
        $settings = new Settings;
        foreach (['mailGraphTenantId' => 'tenant-1', 'mailGraphClientId' => 'client-1', 'mailGraphSecret' => 'secret-1', 'mailSender' => 'info@voorbeeld.nl'] as $key => $value) {
            $settings->set($key, $value);
        }
        Http::fake([
            'login.microsoftonline.com/*' => Http::response(['access_token' => 'tok', 'expires_in' => 3599]),
            'graph.microsoft.com/*' => Http::response('', 202),
            'api.mollie.com/*' => Http::response([]),
        ]);
    }

    /** Runs the queued mail as the worker does: in another process, so without the context of the request. */
    private function work(int $jobs): void
    {
        $this->assertSame($jobs, DB::table('jobs')->count());
        Context::flush();
        Artisan::call('queue:work', ['--stop-when-empty' => true, '--memory' => 4096, '--queue' => (string) DB::table('jobs')->pluck('queue')->unique()->implode(',')]);
        $this->assertSame(0, DB::table('jobs')->count(), Artisan::output());
        $this->assertSame(0, DB::table('failed_jobs')->count());
    }

    /** @return list<string> the first recipient of every mail that left */
    private function sent(): array
    {
        return array_values(Http::recorded(static fn (Request $request): bool => str_ends_with($request->url(), '/sendMail'))
            ->map(static function (array $pair): string {
                $address = data_get($pair[0]->data(), 'message.toRecipients.0.emailAddress.address');

                return is_string($address) ? $address : '';
            })->all());
    }

    private function cancelled(): OrderCancelledMail
    {
        return new OrderCancelledMail('W-1', 'Geannuleerd', ['Tekst'], null);
    }

    public function test_a_mail_sent_with_a_button_goes_out_through_the_queue(): void
    {
        $user = User::factory()->admin()->create(['email' => 'collega@example.test']);

        $this->actingAs($user)->postJson('/api/admin/mail/test')->assertSuccessful();
        $this->work(1);

        $this->assertSame(['collega@example.test'], $this->sent());
    }

    public function test_a_mail_of_the_scheduler_stays_in_the_log_also_after_a_mail_with_a_button(): void
    {
        $user = User::factory()->admin()->create(['email' => 'collega@example.test']);
        $this->actingAs($user)->postJson('/api/admin/mail/test')->assertSuccessful();
        Context::flush();
        Mail::to('klant@example.test')->queue($this->cancelled());
        Mail::to('klant@example.test')->queue(new TestMail);

        $this->work(3);

        $this->assertSame(['collega@example.test'], $this->sent());
    }

    public function test_a_request_without_a_send_button_holds_its_mail(): void
    {
        Route::post('/api/teststand-probe', fn () => Mail::to('klant@example.test')->queue($this->cancelled()))->name('orders.probe');

        $this->postJson('/api/teststand-probe')->assertOk();
        $this->work(1);

        $this->assertSame([], $this->sent());
    }

    public function test_automatic_mail_goes_only_to_the_test_address(): void
    {
        Mail::to('Tester@example.test')->queue($this->cancelled());
        Mail::to('tester@example.test')->bcc('klant@example.test')->queue($this->cancelled());
        $this->work(2);
        $this->assertSame(['Tester@example.test'], $this->sent());

        config(['app.test_stand.mail_to' => '']);
        $log = Log::spy();
        Mail::to('tester@example.test')->queue($this->cancelled());
        $this->work(1);
        $log->shouldHaveReceived('info', ['Teststand: automatische mail tegengehouden.', ['soort' => 'OrderCancelledMail']]);
        $this->assertCount(1, $this->sent());
    }

    public function test_every_send_button_exists_and_needs_a_signed_in_user(): void
    {
        foreach (TestStand::SEND_BUTTONS as $name) {
            $route = Route::getRoutes()->getByName($name);
            $this->assertNotNull($route, $name);
            $this->assertContains('auth:sanctum', $route->gatherMiddleware(), $name);
        }
    }

    public function test_the_mail_screen_says_that_only_mail_with_a_button_goes(): void
    {
        $this->actingAs(User::factory()->admin()->create())->getJson('/api/admin/mail')->assertOk()->assertJsonPath('delivery', 'test');
    }

    public function test_mollie_is_called_with_a_test_key_only(): void
    {
        Http::withToken('test_abc')->get('https://api.mollie.com/v2/methods');
        Http::assertSentCount(1);

        $this->expectException(ConnectionException::class);
        Http::withToken('live_abc')->get('https://api.mollie.com/v2/methods');
    }

    public function test_without_a_test_stand_nothing_changes(): void
    {
        config(['app.test_stand.on' => false, 'queue.default' => 'sync']);
        Mail::to('tester@example.test')->send(new TestMail);
        $this->assertSame([], $this->sent());

        config(['mail.settings_win' => true]);
        Mail::to('klant@example.test')->send(new TestMail);
        $this->assertSame(['klant@example.test'], $this->sent());
    }
}
