<?php

namespace Tests\Feature\Domains\ServiceRequests;

use App\Domains\Invoices\InvoiceSettings;
use App\Domains\Klanten\Customer;
use App\Domains\ServiceRequests\Season\SeasonReminderMail;
use App\Domains\ServiceRequests\Season\SeasonReminders;
use App\Domains\ServiceRequests\Season\SeasonReminderSettings;
use App\Domains\ServiceRequests\Season\SeasonUnsubscribe;
use App\Domains\Settings\Settings;
use App\Domains\Team\Http\RejectCustomerAccount;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Seizoensherinneringen (ADR 0102): one mail per customer per year, the portal shows it and the customer can stop the mails. */
final class SeasonRemindersTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        // Customers no longer reach the app API (TAK-0170, RejectCustomerAccountTest); the portal code stays and keeps
        // its own tests, so it can come back without surprises.
        $this->withoutMiddleware(RejectCustomerAccount::class);
        CarbonImmutable::setTestNow('2026-03-20 09:00:00');
        config(['services.microsoft_graph.tenant_id' => 'tenant', 'services.microsoft_graph.client_id' => 'client', 'services.microsoft_graph.client_secret' => 'secret', 'mail.from.address' => 'info@example.nl']);
        app(InvoiceSettings::class)->saveProfile(['company_name' => 'Testbedrijf', 'email' => 'kantoor@example.test']);
        $this->admin = User::factory()->admin()->create();
    }

    public function test_settings_need_the_right_and_are_cleaned(): void
    {
        $this->getJson('/api/admin/season-reminders')->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->getJson('/api/admin/season-reminders')->assertForbidden();

        $this->actingAs($this->admin);
        $this->getJson('/api/admin/season-reminders')->assertOk()->assertJsonPath('enabled', false)->assertJsonPath('items.0.key', 'voorjaar')->assertJsonCount(2, 'items');
        $this->putJson('/api/admin/season-reminders', ['items' => [
            ['key' => 'zomer', 'title' => 'Zomercontrole', 'month' => 2, 'day' => 31, 'text' => 'Even kijken.'],
        ]])->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.day', 28);
        $this->putJson('/api/admin/season-reminders', ['items' => 'geen lijst'])->assertUnprocessable();
        $this->putJson('/api/admin/season-reminders', ['items' => [['key' => 'Fout Sleutel', 'title' => 'Weg', 'month' => 1, 'day' => 1]]])->assertUnprocessable()->assertJsonValidationErrors(['items.0.key']);
    }

    public function test_the_round_mails_each_customer_once_and_respects_opt_out(): void
    {
        Mail::fake();
        $this->moduleOn();
        $this->customerWithWorkOrder('Jan Tuin', 'jan@example.com');
        [$piet] = $this->customerWithWorkOrder('Piet Gras', 'piet@example.com');
        $piet->forceFill(['preferences' => ['seasonReminders' => false]])->save();
        $this->customerAccount('Zonder Werk', 'zonder@example.com');

        $this->assertSame(['sent' => 1, 'skipped' => 1], app(SeasonReminders::class)->run());
        $this->assertSame(['sent' => 0, 'skipped' => 0], app(SeasonReminders::class)->run());
        Mail::assertQueued(SeasonReminderMail::class, 1);
        Mail::assertQueued(SeasonReminderMail::class, fn (SeasonReminderMail $mail): bool => $mail->hasTo('jan@example.com') && $mail->mailSubject === 'Beregening weer opstarten');
        $this->assertSame(2, DB::table('season_reminders_sent')->where('reminder_key', 'voorjaar')->where('year', 2026)->count());
        $this->assertSame(1, DB::table('season_reminders_sent')->where('skipped', true)->count());

        // After the mail window nothing goes out any more.
        DB::table('season_reminders_sent')->delete();
        $this->assertSame(['sent' => 0, 'skipped' => 0], app(SeasonReminders::class)->run(CarbonImmutable::parse('2026-04-10', 'Europe/Amsterdam')));
    }

    public function test_the_mail_points_to_pages_a_customer_can_open(): void
    {
        Mail::fake();
        $this->moduleOn();
        app(Settings::class)->set('shopPublicUrl', 'https://shop.test/');
        [$user] = $this->customerWithWorkOrder('Jan Tuin', 'jan@example.com');

        app(SeasonReminders::class)->run();
        Mail::assertQueued(SeasonReminderMail::class, function (SeasonReminderMail $mail) use ($user): bool {
            $html = $mail->render();
            $this->assertStringContainsString('href="https://shop.test/contact/"', $html);
            $this->assertStringNotContainsStringIgnoringCase('portaal', $html);
            $this->assertStringContainsString('Meld u af', $html);
            $this->assertSame(SeasonUnsubscribe::url('https://shop.test/', $user->id), $mail->unsubscribeUrl);

            return true;
        });
    }

    public function test_nothing_goes_out_with_the_module_off(): void
    {
        Mail::fake();
        $this->customerWithWorkOrder('Jan Tuin', 'jan@example.com');

        $this->assertSame(['sent' => 0, 'skipped' => 0], app(SeasonReminders::class)->run());
        Mail::assertNothingQueued();
    }

    public function test_portal_shows_the_reminder_and_the_customer_stops_the_mails(): void
    {
        $this->getJson('/api/portal/season')->assertUnauthorized();
        $this->moduleOn();
        [$user] = $this->customerAccount('Jan Tuin', 'jan@example.com');
        $this->actingAs($user);

        $this->getJson('/api/portal/season')->assertOk()->assertJsonPath('subscribed', true)
            ->assertJsonCount(1, 'reminders')->assertJsonPath('reminders.0.key', 'voorjaar')->assertJsonPath('reminders.0.date', '2026-03-15');
        $this->putJson('/api/portal/season', ['subscribed' => false])->assertOk()->assertJsonPath('subscribed', false);
        $this->assertFalse($user->refresh()->preferences['seasonReminders'] ?? true);
        $this->putJson('/api/portal/season', [])->assertUnprocessable();

        $this->actingAs($this->admin);
        $this->getJson('/api/portal/season')->assertForbidden();
    }

    public function test_the_reminder_window_spans_the_new_year(): void
    {
        $items = SeasonReminderSettings::clean([['key' => 'winter', 'title' => 'Winter', 'month' => 12, 'day' => 20, 'text' => '']]);
        $due = SeasonReminderSettings::active($items, CarbonImmutable::parse('2027-01-05', 'Europe/Amsterdam'), 21);
        $this->assertSame(2026, $due[0]['year'] ?? null);
        $this->assertSame([], SeasonReminderSettings::active($items, CarbonImmutable::parse('2027-01-15', 'Europe/Amsterdam'), 21));
    }

    private function moduleOn(): void
    {
        $this->actingAs($this->admin);
        $this->putJson('/api/admin/modules', ['flags' => [SeasonReminderSettings::MODULE => true]])->assertOk();
    }

    /**
     * @return array{User, Customer}
     */
    private function customerWithWorkOrder(string $name, string $email): array
    {
        [$user, $customer] = $this->customerAccount($name, $email);
        $this->actingAs($this->admin);
        $id = $this->postJson('/api/workorders', ['title' => 'Aanleg', 'customer' => ['name' => $name]])->assertCreated()->json('id');
        DB::table('work_orders')->where('id', $id)->update(['customer_id' => $customer->id]);

        return [$user, $customer];
    }

    /**
     * @return array{User, Customer}
     */
    private function customerAccount(string $name, string $email): array
    {
        $user = User::factory()->withRole('klant')->create(['name' => $name, 'email' => Str::random(6).'@example.org']);
        $customer = new Customer;
        $customer->forceFill(['name' => $name, 'email' => $email, 'user_id' => $user->id])->save();

        return [$user, $customer];
    }
}
