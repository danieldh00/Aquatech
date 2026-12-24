<?php

namespace Tests\Feature\Domains\CustomerNotes;

use App\Domains\CustomerNotes\CustomerNotePersonData;
use App\Domains\Klanten\Customer;
use App\Domains\Push\Jobs\SendWebPush;
use App\Domains\Push\PushDevices;
use App\Domains\Push\PushTopic;
use App\Domains\Push\WebPushCrypto;
use App\Domains\Settings\Settings;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Customer notes from the mobile app (Melding: TAK-0343): written with `pwa.klanten`, read and handled with `klanten`,
 * pushed to the colleague they are for, closed by the module part, and part of the customer's AVG data.
 */
final class CustomerNotesTest extends TestCase
{
    use RefreshDatabase;

    private function customer(string $name = 'Familie Jansen'): Customer
    {
        $customer = new Customer;
        $customer->forceFill(['name' => $name])->save();

        return $customer;
    }

    private function phoneOf(User $user): void
    {
        $keys = WebPushCrypto::newKeyPair();
        app(PushDevices::class)->register($user, 'https://fcm.googleapis.com/fcm/send/'.Str::random(12), WebPushCrypto::base64UrlEncode($keys['public']), WebPushCrypto::base64UrlEncode(random_bytes(16)), 'Android');
    }

    public function test_the_routes_need_login_and_the_right(): void
    {
        $customer = $this->customer();
        $note = (string) Str::uuid7();
        $this->getJson("/api/customers/{$customer->id}/notes")->assertUnauthorized();
        $this->postJson("/api/customers/{$customer->id}/notes", ['kind' => 'gesprek', 'body' => 'x'])->assertUnauthorized();
        $this->getJson('/api/customer-notes')->assertUnauthorized();
        $this->postJson("/api/customer-notes/{$note}/handle")->assertUnauthorized();

        $this->actingAs(User::factory()->withRole('klant')->create());
        $this->getJson("/api/customers/{$customer->id}/notes")->assertForbidden();
        $this->postJson("/api/customers/{$customer->id}/notes", ['kind' => 'gesprek', 'body' => 'x'])->assertForbidden();
        $this->getJson('/api/customer-notes')->assertForbidden();
        $this->getJson('/api/customer-notes/colleagues')->assertForbidden();
        $this->postJson("/api/customer-notes/{$note}/handle")->assertForbidden();
    }

    public function test_a_note_is_validated_stored_and_listed_on_the_customer_and_in_the_inbox(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $customer = $this->customer();

        $this->postJson("/api/customers/{$customer->id}/notes", ['kind' => 'iets', 'body' => ''])->assertUnprocessable()->assertJsonValidationErrors(['kind', 'body']);
        $this->postJson("/api/customers/{$customer->id}/notes", ['kind' => 'klacht', 'body' => '   '])->assertUnprocessable()->assertJsonValidationErrors(['body']);
        $this->postJson("/api/customers/{$customer->id}/notes", ['kind' => 'klacht', 'body' => str_repeat('x', 2001)])->assertUnprocessable()->assertJsonValidationErrors(['body']);
        $this->postJson('/api/customers/'.Str::uuid7().'/notes', ['kind' => 'klacht', 'body' => 'x'])->assertNotFound();

        $id = $this->postJson("/api/customers/{$customer->id}/notes", ['kind' => 'gesprek', 'body' => '  Wil sproeier zone 3 verplaatsen  '])
            ->assertCreated()->assertJsonPath('body', 'Wil sproeier zone 3 verplaatsen')->assertJsonPath('kind_label', 'Gesprek')
            ->assertJsonPath('status', 'nieuw')->assertJsonPath('author_name', $admin->name)->assertJsonPath('for_name', null)->json('id');

        $this->getJson("/api/customers/{$customer->id}/notes")->assertOk()->assertJsonCount(1, 'notes')->assertJsonPath('notes.0.id', $id);
        $this->getJson('/api/customer-notes?filter=open')->assertOk()->assertJsonCount(1, 'notes')->assertJsonPath('notes.0.customer_name', 'Familie Jansen')
            ->assertJsonPath('counts.open', 1)->assertJsonPath('counts.mine', 0);
        $this->getJson('/api/customer-notes?filter=mine')->assertOk()->assertJsonCount(0, 'notes');
        $this->getJson('/api/customer-notes?filter=handled')->assertOk()->assertJsonCount(0, 'notes');
    }

    public function test_the_note_for_a_colleague_is_pushed_and_shows_in_their_inbox_until_handled(): void
    {
        Queue::fake();
        $writer = User::factory()->admin()->create();
        $colleague = User::factory()->admin()->create();
        $this->phoneOf($colleague);
        $customer = $this->customer();
        $this->actingAs($writer);

        $this->postJson("/api/customers/{$customer->id}/notes", ['kind' => 'afspraak', 'body' => 'Dinsdag 14u langs', 'for_user_id' => (string) Str::uuid7()])
            ->assertUnprocessable()->assertJsonValidationErrors(['for_user_id']);
        $id = $this->postJson("/api/customers/{$customer->id}/notes", ['kind' => 'afspraak', 'body' => 'Dinsdag 14u langs', 'for_user_id' => $colleague->id])
            ->assertCreated()->assertJsonPath('for_name', $colleague->name)->json('id');

        Queue::assertPushed(SendWebPush::class, 1);
        $this->assertSame('klantnotities', PushTopic::CustomerNotes->value);

        $this->actingAs($colleague);
        $this->getJson('/api/customer-notes/counts')->assertOk()->assertJsonPath('mine', 1)->assertJsonPath('open', 1);
        $this->getJson('/api/customer-notes?filter=mine')->assertOk()->assertJsonCount(1, 'notes');

        $noteId = is_string($id) ? $id : '';
        $this->postJson("/api/customer-notes/{$noteId}/handle")->assertOk()->assertJsonPath('status', 'afgehandeld')->assertJsonPath('handled_by_name', $colleague->name);
        $this->getJson('/api/customer-notes?filter=mine')->assertJsonCount(0, 'notes')->assertJsonPath('counts.mine', 0);
        $this->getJson('/api/customer-notes?filter=handled')->assertJsonCount(1, 'notes')->assertJsonPath('notes.0.status_label', 'Afgehandeld');
        // Handling again changes nothing.
        $this->postJson("/api/customer-notes/{$noteId}/handle")->assertOk()->assertJsonPath('handled_by_name', $colleague->name);
        $this->postJson('/api/customer-notes/'.Str::uuid7().'/handle')->assertNotFound();
    }

    public function test_a_note_for_yourself_is_not_pushed_and_a_repeated_save_stores_it_once(): void
    {
        Queue::fake();
        $writer = User::factory()->admin()->create();
        $this->phoneOf($writer);
        $customer = $this->customer();
        $this->actingAs($writer);

        $first = $this->withHeader('Idempotency-Key', 'sleutel-12345678')->postJson("/api/customers/{$customer->id}/notes", ['kind' => 'overig', 'body' => 'Voor mezelf', 'for_user_id' => $writer->id])->assertCreated()->json('id');
        $again = $this->withHeader('Idempotency-Key', 'sleutel-12345678')->postJson("/api/customers/{$customer->id}/notes", ['kind' => 'overig', 'body' => 'Voor mezelf', 'for_user_id' => $writer->id])->assertCreated()->json('id');

        $this->assertSame($first, $again);
        $this->assertDatabaseCount('customer_notes', 1);
        Queue::assertNotPushed(SendWebPush::class);
    }

    public function test_the_colleagues_list_has_no_default_until_the_setting_is_chosen(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->getJson('/api/customer-notes/colleagues')->assertOk()->assertJsonPath('default_id', null);
    }

    public function test_the_colleagues_list_has_the_default_from_the_setting(): void
    {
        $admin = User::factory()->admin()->create();
        $other = User::factory()->admin()->create();
        app(Settings::class)->set('customerNoteDefaultUser', $other->id);
        User::factory()->withRole('klant')->create();
        User::factory()->admin()->disabled()->create();
        $this->actingAs($admin);

        // Staff with the right `klanten` only: not the customer account, not the disabled user.
        $this->getJson('/api/customer-notes/colleagues')->assertOk()->assertJsonCount(2, 'users')->assertJsonPath('default_id', $other->id);
    }

    /** Melding: TAK-0414. */
    public function test_the_privacy_export_shows_the_dutch_time_of_a_note(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $customer = $this->customer();
        $this->travelTo(CarbonImmutable::parse('2026-07-01 22:30:00', 'UTC'));
        $this->postJson("/api/customers/{$customer->id}/notes", ['kind' => 'gesprek', 'body' => 'x'])->assertCreated();

        $sheet = app(CustomerNotePersonData::class)->sheets($customer)[0];

        $this->assertSame('2026-07-02 00:30:00', $sheet->rows[0][0] ?? null);
    }

    public function test_the_module_switched_off_closes_writing_and_keeps_reading(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $customer = $this->customer();
        $this->putJson('/api/admin/modules', ['flags' => ['pwa-klantnotities' => false]])->assertOk();

        $this->postJson("/api/customers/{$customer->id}/notes", ['kind' => 'gesprek', 'body' => 'x'])->assertStatus(409)->assertJsonPath('code', 'module_off');
        $this->getJson("/api/customers/{$customer->id}/notes")->assertOk();
        $this->getJson('/api/customer-notes')->assertOk();
    }

    public function test_the_notes_keep_working_on_the_pc_while_the_mobile_app_is_off(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $customer = $this->customer();
        $this->putJson('/api/admin/modules', ['flags' => ['pwa' => false]])->assertOk();

        $this->postJson("/api/customers/{$customer->id}/notes", ['kind' => 'gesprek', 'body' => 'x'])->assertCreated();
    }

    public function test_the_topic_follows_the_module(): void
    {
        $this->assertSame(['pwa-klantnotities'], PushTopic::CustomerNotes->modules());
        $this->assertContains(PushTopic::CustomerNotes, PushTopic::choices());
    }

    public function test_a_customer_or_note_of_another_organisation_is_not_found(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $customer = $this->customer();
        $id = $this->postJson("/api/customers/{$customer->id}/notes", ['kind' => 'gesprek', 'body' => 'x'])->assertCreated()->json('id');

        $other = Tenant::query()->create(['name' => 'Andere organisatie']);
        DB::table('customer_notes')->update(['tenant_id' => $other->id]);
        DB::table('customers')->update(['tenant_id' => $other->id]);

        $this->getJson("/api/customers/{$customer->id}/notes")->assertNotFound();
        $this->postJson("/api/customers/{$customer->id}/notes", ['kind' => 'gesprek', 'body' => 'x'])->assertNotFound();
        $noteId = is_string($id) ? $id : '';
        $this->postJson("/api/customer-notes/{$noteId}/handle")->assertNotFound();
        $this->getJson('/api/customer-notes?filter=open')->assertOk()->assertJsonPath('notes', []);
    }
}
