<?php

namespace Tests\Feature\Domains\WorkOrders;

use App\Domains\Settings\Settings;
use App\Domains\Team\Role;
use App\Domains\WorkOrders\Mail\AppointmentAnsweredMail;
use App\Domains\WorkOrders\Mail\AppointmentMail;
use App\Domains\WorkOrders\WorkOrder;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * The appointment link of a work order (ADR 0081): share, send, the public page with its answer, Mijn dag and the
 * list of work orders still to plan.
 */
final class AppointmentsTest extends TestCase
{
    use RefreshDatabase;

    /** The moment of planned(), as the page of the customer sends it back. */
    private const array MOMENT = ['planned_date' => '2026-12-08', 'start_time' => '08:00', 'end_time' => null, 'days' => 1];

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-12-01 09:00:00');
        app(Settings::class)->set('appPublicUrl', 'https://app.example.test/');
        config([
            'services.microsoft_graph.tenant_id' => 'tenant', 'services.microsoft_graph.client_id' => 'client',
            'services.microsoft_graph.client_secret' => 'geheim', 'mail.from.address' => 'kantoor@example.test',
        ]);
        app(Settings::class)->set('quoteProfile', ['companyName' => 'Testbedrijf', 'email' => 'kantoor@example.test', 'phone' => '0341-000000']);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_routes_need_sign_in_and_the_right_planning(): void
    {
        $this->postJson('/api/workorders/'.Str::uuid().'/share')->assertUnauthorized();
        $this->getJson('/api/my-day')->assertUnauthorized();

        $this->actingAs(User::factory()->admin()->create());
        $id = $this->planned();
        $this->postJson('/api/workorders/'.$id.'/share')->assertOk();

        $this->actingAs($this->worker());
        // The link is a bearer link to the customer's page: without planning only whether it exists.
        $this->getJson('/api/workorders/'.$id)->assertOk()->assertJsonPath('share.active', true)->assertJsonPath('share.url', null);
        $this->postJson('/api/workorders/'.$id.'/share')->assertForbidden();
        $this->deleteJson('/api/workorders/'.$id.'/share')->assertForbidden();
        $this->getJson('/api/workorders/'.$id.'/appointment-mail')->assertForbidden();
        $this->postJson('/api/workorders/'.$id.'/send', ['to' => 'klant@example.test'])->assertForbidden();
        $this->getJson('/api/my-day')->assertOk();
    }

    public function test_foreign_work_order_gives_404(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->planned();
        DB::table('work_orders')->where('id', $id)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);

        $this->postJson('/api/workorders/'.$id.'/share')->assertNotFound();
        $this->getJson('/api/workorders/'.$id.'/appointment-mail')->assertNotFound();
        $this->postJson('/api/workorders/'.$id.'/send', ['to' => 'klant@example.test'])->assertNotFound();
    }

    public function test_share_send_and_answer_through_the_public_link(): void
    {
        Mail::fake();
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->planned();

        $this->postJson('/api/workorders/'.$id.'/send', ['to' => 'geen-adres'])->assertUnprocessable()->assertJsonValidationErrors('to');
        $sent = $this->postJson('/api/workorders/'.$id.'/send', ['to' => 'klant@example.test'])->assertOk()
            ->assertJsonPath('share.active', true)->assertJsonPath('share.sent_to', 'klant@example.test')->assertJsonPath('appointment.state', 'wacht');
        $url = $this->text($sent->json('share.url'));
        $this->assertStringStartsWith('https://app.example.test/app/afspraak#t=', $url);
        Mail::assertQueued(AppointmentMail::class, 1);
        $token = substr($url, strpos($url, '#t=') + 3);

        // A visit marks the link as seen; a preview from the office does not.
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/public/appointment?preview=1', ['X-Afspraak-Token' => $token])->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertNull(WorkOrder::query()->whereKey($id)->sole()->viewed_at);
        $this->getJson('/api/public/appointment', ['X-Afspraak-Token' => $token])->assertOk()
            ->assertJsonPath('appointment.planned_date', '2026-12-08')->assertJsonPath('appointment.appointment.state', 'wacht')
            ->assertJsonPath('profile.company_name', 'AquaTechService')->assertJsonMissingPath('appointment.internal_note');
        $this->assertNotNull(WorkOrder::query()->whereKey($id)->sole()->viewed_at);

        $this->postJson('/api/public/appointment/respond', ['answer' => 'ander_moment', 'name' => 'Klant', 'reason' => '', 'moment' => self::MOMENT], ['X-Afspraak-Token' => $token])
            ->assertUnprocessable();
        $this->postJson('/api/public/appointment/respond', ['answer' => 'bevestigd', 'name' => 'Klant', 'moment' => self::MOMENT], ['X-Afspraak-Token' => $token])
            ->assertOk()->assertJsonPath('appointment.appointment.state', 'bevestigd');
        $this->postJson('/api/public/appointment/respond', ['answer' => 'bevestigd', 'name' => 'Klant', 'moment' => self::MOMENT], ['X-Afspraak-Token' => $token])
            ->assertConflict()->assertJsonPath('code', 'answered');
        Mail::assertQueued(AppointmentAnsweredMail::class, 1);

        // A new moment asks again.
        $this->actingAs(User::factory()->admin()->create());
        $this->postJson('/api/workorders/'.$id.'/schedule', ['planned_date' => '2026-12-09', 'start_time' => '08:00'])->assertOk()
            ->assertJsonPath('appointment_state', 'wacht');

        // Withdrawn: the link no longer opens.
        $this->deleteJson('/api/workorders/'.$id.'/share')->assertOk()->assertJsonPath('share.active', false);
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/public/appointment', ['X-Afspraak-Token' => $token])->assertNotFound()->assertJsonPath('code', 'link_unavailable');
    }

    public function test_the_customer_never_confirms_a_moment_he_did_not_see(): void
    {
        Mail::fake();
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->planned();
        $url = $this->text($this->postJson('/api/workorders/'.$id.'/share')->assertOk()->json('share.url'));
        $token = ['X-Afspraak-Token' => substr($url, strpos($url, '#t=') + 3)];
        // The page is open at the customer while the planner moves the work.
        $this->postJson('/api/workorders/'.$id.'/schedule', ['planned_date' => '2026-12-10', 'start_time' => '13:00'])->assertOk();
        $this->app['auth']->forgetGuards();

        $this->postJson('/api/public/appointment/respond', ['answer' => 'bevestigd', 'name' => 'Klant', 'moment' => self::MOMENT], $token)
            ->assertConflict()->assertJsonPath('code', 'moment_changed');
        $this->postJson('/api/public/appointment/respond', ['answer' => 'bevestigd', 'name' => 'Klant'], $token)->assertJsonValidationErrors('moment');
        $this->getJson('/api/public/appointment', $token)->assertOk()->assertJsonPath('appointment.appointment.state', 'wacht');
        Mail::assertNotQueued(AppointmentAnsweredMail::class);

        $this->postJson('/api/public/appointment/respond', ['answer' => 'bevestigd', 'name' => 'Klant', 'moment' => ['planned_date' => '2026-12-10', 'start_time' => '13:00', 'end_time' => null, 'days' => 1]], $token)
            ->assertOk()->assertJsonPath('appointment.appointment.state', 'bevestigd');
    }

    public function test_public_link_refuses_wrong_tokens_and_past_moments(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->planned();
        $url = $this->text($this->postJson('/api/workorders/'.$id.'/share')->assertOk()->json('share.url'));
        $token = substr($url, strpos($url, '#t=') + 3);
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/public/appointment')->assertNotFound();
        $this->getJson('/api/public/appointment', ['X-Afspraak-Token' => 'kort'])->assertNotFound();
        $this->getJson('/api/public/appointment', ['X-Afspraak-Token' => str_repeat('a', 32)])->assertNotFound();
        $this->postJson('/api/public/appointment/respond', ['answer' => 'weet niet', 'name' => 'Klant', 'moment' => self::MOMENT], ['X-Afspraak-Token' => $token])->assertUnprocessable();

        CarbonImmutable::setTestNow('2026-12-10 09:00:00');
        $this->postJson('/api/public/appointment/respond', ['answer' => 'bevestigd', 'name' => 'Klant', 'moment' => self::MOMENT], ['X-Afspraak-Token' => $token])
            ->assertConflict()->assertJsonPath('code', 'past');

        // The link expires 180 days after sharing or 90 after the planned date, whichever is later.
        CarbonImmutable::setTestNow('2027-06-01 09:00:00');
        $this->getJson('/api/public/appointment', ['X-Afspraak-Token' => $token])->assertNotFound();
    }

    public function test_send_needs_a_date_and_the_address_of_the_app(): void
    {
        Mail::fake();
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->id($this->postJson('/api/workorders', ['title' => 'Zonder datum'])->assertCreated());
        $this->postJson('/api/workorders/'.$id.'/send', ['to' => 'klant@example.test'])->assertConflict()->assertJsonPath('code', 'not_planned');

        $planned = $this->planned();
        app(Settings::class)->set('appPublicUrl', '');
        $this->postJson('/api/workorders/'.$planned.'/send', ['to' => 'klant@example.test'])->assertConflict()->assertJsonPath('code', 'public_url_missing');
        $this->assertNull(WorkOrder::query()->whereKey($planned)->sole()->share_hash);
        Mail::assertNothingQueued();
    }

    public function test_a_cancelled_work_order_gets_no_new_link_or_mail(): void
    {
        Mail::fake();
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->planned();
        WorkOrder::query()->whereKey($id)->update(['status' => WorkOrder::CANCELLED]);

        $this->postJson('/api/workorders/'.$id.'/share')->assertConflict()->assertJsonPath('code', 'closed');
        $this->postJson('/api/workorders/'.$id.'/send', ['to' => 'klant@example.test'])->assertConflict()->assertJsonPath('code', 'closed');
        Mail::assertNothingQueued();
    }

    public function test_my_day_and_work_orders_to_plan(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $today = $this->id($this->postJson('/api/workorders', ['title' => 'Vandaag', 'instructions' => 'Sleutel bij buren'])->assertCreated());
        $this->postJson('/api/workorders/'.$today.'/schedule', ['planned_date' => '2026-11-30', 'days' => 3, 'assignee_id' => $admin->id])->assertOk();
        $this->planned();
        $loose = $this->id($this->postJson('/api/workorders', ['title' => 'Nog plannen'])->assertCreated());

        $this->getJson('/api/my-day')->assertOk()->assertJsonPath('date', '2026-12-01')->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.id', $today)->assertJsonPath('items.0.day_number', 2)->assertJsonPath('items.0.total_days', 3)
            ->assertJsonPath('items.0.instructions', 'Sleutel bij buren');
        $this->getJson('/api/my-day?date=1-12-2026')->assertUnprocessable();
        $this->getJson('/api/workorders?unplanned=1')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $loose);
    }

    private function planned(): string
    {
        $id = $this->id($this->postJson('/api/workorders', [
            'title' => 'Onderhoud', 'customer' => ['name' => 'Fam. Jansen', 'email' => 'klant@example.test'], 'internal_note' => 'geheim',
        ])->assertCreated());
        $this->postJson('/api/workorders/'.$id.'/schedule', ['planned_date' => '2026-12-08', 'start_time' => '08:00'])->assertOk();

        return $id;
    }

    private function worker(): User
    {
        $role = new Role;
        $role->forceFill(['key' => 'uitvoerder-'.Str::lower(Str::random(6)), 'name' => 'Uitvoerder', 'kind' => 'medewerker', 'locked' => false, 'description' => '', 'rights' => ['werkorders.volledig', 'werkorders.uitvoerder']])->save();

        return User::factory()->create(['role_id' => $role->id]);
    }

    private function text(mixed $value): string
    {
        $this->assertIsString($value);

        return $value;
    }

    /**
     * @param  TestResponse<JsonResponse>  $response
     */
    private function id(TestResponse $response): string
    {
        return $this->text($response->json('id'));
    }
}
