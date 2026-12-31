<?php

namespace Tests\Feature\Domains\Inquiries;

use App\Domains\Inquiries\GuestInquiryData;
use App\Domains\Inquiries\Inquiries;
use App\Domains\Inquiries\Inquiry;
use App\Domains\Klanten\Customer;
use App\Domains\Klanten\PersonData\PersonDataService;
use App\Domains\Klanten\PersonData\PersonSheet;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Aanvragen (ADR 0191, Melding: TAK-0620): kept per site with their own number, listed and handled by staff with the
 * customer rights, and removed twelve months after they were closed.
 */
final class InquiriesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array{kind?: string, name?: string, email?: string, phone?: ?string, reference?: ?string, message?: string}  $extra
     */
    private function receive(string $site = Inquiry::SHOP, array $extra = []): Inquiry
    {
        return app(Inquiries::class)->receive($site, [
            'kind' => 'advies', 'name' => 'Jan Tuin', 'email' => 'jan@example.nl', 'phone' => '0612345678', 'reference' => null,
            'message' => "Hoeveel sproeiers\nheb ik nodig?", ...$extra,
        ]);
    }

    public function test_the_routes_need_login_and_the_right(): void
    {
        $url = '/api/inquiries/'.$this->receive()->id;
        $this->getJson('/api/inquiries')->assertUnauthorized();
        $this->getJson($url)->assertUnauthorized();
        $this->putJson($url, ['status' => 'afgehandeld'])->assertUnauthorized();

        $this->actingAs(User::factory()->withRole('klant')->create());
        $this->getJson('/api/inquiries')->assertForbidden();
        $this->getJson($url)->assertForbidden();
        $this->putJson($url, ['status' => 'afgehandeld'])->assertForbidden();

        // Reading does not allow handling.
        $this->actingAs(User::factory()->withRights('klanten.inzien')->create());
        $this->getJson('/api/inquiries')->assertOk()->assertJsonPath('total', 1);
        $this->getJson($url)->assertOk();
        $this->putJson($url, ['status' => 'afgehandeld'])->assertForbidden();
    }

    public function test_each_site_numbers_its_own_aanvragen(): void
    {
        $numbers = [$this->receive()->number(), $this->receive(Inquiry::SERVICE)->number(), $this->receive()->number(), $this->receive(Inquiry::SERVICE)->number()];

        $this->assertSame(['SH-1001', 'AS-1001', 'SH-1002', 'AS-1002'], $numbers);
    }

    public function test_the_number_of_a_deleted_aanvraag_never_comes_back(): void
    {
        $this->receive();
        $this->receive()->delete();
        $this->assertSame('SH-1003', $this->receive()->number());
    }

    public function test_the_list_filters_and_shows_new_ones_first(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $old = $this->receive();
        $busy = $this->receive(extra: ['kind' => 'retour', 'name' => 'Els Gazon', 'email' => 'els@example.nl']);
        $closed = $this->receive();
        $service = $this->receive(Inquiry::SERVICE);
        $busy->forceFill(['status' => 'in_behandeling', 'created_at' => now()->addMinute()])->save();
        $closed->forceFill(['status' => 'afgehandeld', 'closed_at' => now()])->save();

        $this->getJson('/api/inquiries?site=aquatechshop')->assertOk()->assertJsonPath('total', 2)
            ->assertJsonPath('items.0.id', $old->id)->assertJsonPath('items.0.excerpt', 'Hoeveel sproeiers heb ik nodig?')->assertJsonPath('items.1.id', $busy->id);
        $this->getJson('/api/inquiries?site=aquatechservice')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('items.0.id', $service->id);
        $this->getJson('/api/inquiries?site=aquatechshop&status=alles')->assertJsonPath('total', 3);
        $this->getJson('/api/inquiries?status=afgehandeld')->assertJsonPath('total', 1)->assertJsonPath('items.0.id', $closed->id);
        $this->getJson('/api/inquiries?kind=retour')->assertJsonPath('total', 1)->assertJsonPath('items.0.id', $busy->id);
        $this->getJson('/api/inquiries?per_page=1&page=2&site=aquatechshop')->assertJsonPath('total', 2)->assertJsonCount(1, 'items')->assertJsonPath('items.0.id', $busy->id);
        $this->getJson('/api/inquiries?site=iets&status=x&kind=y&page=0')->assertUnprocessable()->assertJsonValidationErrors(['site', 'status', 'kind', 'page']);
    }

    public function test_searching_finds_a_number_a_name_and_an_address_only_with_the_right_for_contact_data(): void
    {
        $els = $this->receive(extra: ['name' => 'Els Gazon', 'email' => 'els@example.nl', 'phone' => null]);
        $this->receive();
        $this->actingAs(User::factory()->admin()->create());
        foreach (['SH-1001', 'sh-1001', '1001', 'gazon', 'els@example.nl', 'els sproeiers'] as $words) {
            $this->getJson('/api/inquiries?q='.urlencode($words))->assertOk()->assertJsonPath('total', 1)->assertJsonPath('items.0.id', $els->id);
        }
        // The start of a number says which site is meant.
        $service = $this->receive(Inquiry::SERVICE);
        $this->getJson('/api/inquiries?q=AS-1001')->assertJsonPath('total', 1)->assertJsonPath('items.0.id', $service->id);
        $this->getJson('/api/inquiries?site=aquatechshop&q=AS-1001')->assertJsonPath('total', 0);
        $this->getJson('/api/inquiries?q=XX-1001')->assertJsonPath('total', 0);
        $this->getJson('/api/inquiries?q=%25')->assertJsonPath('total', 0);

        $this->actingAs(User::factory()->withRights('klanten.inzien')->create());
        $this->getJson('/api/inquiries?q='.urlencode('els@example.nl'))->assertOk()->assertJsonPath('total', 0);
        $this->getJson("/api/inquiries/{$els->id}")->assertOk()->assertJsonPath('inquiry.email', null)->assertJsonPath('inquiry.name', 'Els Gazon');
    }

    public function test_the_customer_with_the_same_address_is_linked(): void
    {
        $customer = new Customer;
        $customer->forceFill(['name' => 'Jan Tuin', 'company_name' => 'Tuin BV', 'email' => 'Jan@Example.nl'])->save();
        $this->actingAs(User::factory()->admin()->create());

        $this->getJson('/api/inquiries/'.$this->receive()->id)->assertOk()->assertJsonPath('inquiry.customer_id', $customer->id)->assertJsonPath('inquiry.customer_name', 'Tuin BV');
        $this->assertNull($this->receive(extra: ['email' => 'ander@example.nl'])->customer_id);
    }

    public function test_whoever_takes_a_new_one_handles_it_and_closing_is_dated(): void
    {
        $user = User::factory()->admin()->create();
        $colleague = User::factory()->admin()->create();
        $this->actingAs($user);
        $url = '/api/inquiries/'.$this->receive()->id;

        $this->putJson($url, ['status' => 'in_behandeling'])->assertOk()->assertJsonPath('inquiry.assigned_to', $user->id)->assertJsonPath('inquiry.closed_at', null);
        $this->putJson($url, ['assigned_to' => $colleague->id])->assertOk()->assertJsonPath('inquiry.assignee_name', $colleague->name);
        $closed = $this->putJson($url, ['status' => 'afgehandeld'])->assertOk()->assertJsonPath('inquiry.assigned_to', $colleague->id)->json('inquiry.closed_at');
        $this->assertIsString($closed);
        $this->putJson($url, ['status' => 'wacht_op_klant'])->assertOk()->assertJsonPath('inquiry.closed_at', null);
        $this->putJson($url, ['assigned_to' => null])->assertOk()->assertJsonPath('inquiry.assigned_to', null);

        $context = DB::table('audit_log')->where('event', 'aanvraag_bijgewerkt')->value('context');
        $this->assertIsString($context);
        $this->assertStringNotContainsString('Jan', $context);
    }

    public function test_invalid_changes_are_refused(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $url = '/api/inquiries/'.$this->receive()->id;
        $customerAccount = User::factory()->withRole('klant')->create();

        $this->putJson($url, ['status' => 'weg', 'assigned_to' => 'x', 'customer_id' => 'x', 'note' => str_repeat('x', 4001)])
            ->assertUnprocessable()->assertJsonValidationErrors(['status', 'assigned_to', 'customer_id', 'note', 'note_loaded']);
        $this->putJson($url, ['assigned_to' => $customerAccount->id])->assertUnprocessable()->assertJsonValidationErrors(['assigned_to']);
        $this->putJson($url, ['customer_id' => (string) Str::uuid7()])->assertUnprocessable()->assertJsonValidationErrors(['customer_id']);
        $this->getJson('/api/inquiries/'.Str::uuid7())->assertNotFound();
        $this->putJson('/api/inquiries/'.Str::uuid7(), ['status' => 'nieuw'])->assertNotFound();
    }

    public function test_a_note_changed_by_a_colleague_is_never_overwritten(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $url = '/api/inquiries/'.$this->receive()->id;

        $this->putJson($url, ['note' => 'Teruggebeld', 'note_loaded' => ''])->assertOk()->assertJsonPath('inquiry.note', 'Teruggebeld');
        $this->putJson($url, ['note' => 'Iets anders', 'note_loaded' => ''])->assertStatus(409)->assertJsonPath('code', 'note_changed');
        $this->putJson($url, ['note' => 'Teruggebeld, belt morgen', 'note_loaded' => 'Teruggebeld'])->assertOk();
        $this->getJson($url)->assertJsonPath('inquiry.note', 'Teruggebeld, belt morgen');
        $this->putJson($url, ['note' => '', 'note_loaded' => 'Teruggebeld, belt morgen'])->assertOk()->assertJsonPath('inquiry.note', '');
    }

    public function test_an_aanvraag_of_another_organisation_is_not_found(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $url = '/api/inquiries/'.$this->receive()->id;
        $other = Tenant::query()->create(['name' => 'Andere organisatie']);
        DB::table('inquiries')->update(['tenant_id' => $other->id]);
        DB::table('inquiry_numbers')->update(['tenant_id' => $other->id]);

        $this->getJson($url)->assertNotFound();
        $this->putJson($url, ['status' => 'afgehandeld'])->assertNotFound();
        $this->getJson('/api/inquiries?status=alles')->assertOk()->assertJsonPath('total', 0);
        $this->assertSame('SH-1001', $this->receive()->number());
    }

    public function test_the_menu_counts_per_site_what_waits_for_an_answer(): void
    {
        $this->receive();
        $this->receive()->forceFill(['status' => 'in_behandeling'])->save();
        $this->receive()->forceFill(['status' => 'wacht_op_klant'])->save();
        $this->receive()->forceFill(['status' => 'afgehandeld'])->save();
        $this->receive(Inquiry::SERVICE);

        $this->actingAs(User::factory()->admin()->create())->getJson('/api/me')->assertOk()->assertJsonPath('inquiries_shop', 2)->assertJsonPath('inquiries_service', 1);
        $this->actingAs(User::factory()->withRights('nieuws.inzien')->create())->getJson('/api/me')->assertOk()->assertJsonPath('inquiries_shop', 0)->assertJsonPath('inquiries_service', 0);
    }

    public function test_a_guest_is_found_and_erased_by_address_once_everything_is_closed(): void
    {
        $service = app(PersonDataService::class);
        $inquiry = $this->receive();
        $other = $this->receive(extra: ['email' => 'ander@example.nl']);
        $sheet = array_values(array_filter($service->guestSheets('jan@example.nl'), static fn (PersonSheet $sheet): bool => $sheet->name === 'Aanvragen'))[0];
        $this->assertCount(1, $sheet->rows);
        $this->assertContains('SH-1001', $sheet->rows[0]);
        $source = app(GuestInquiryData::class);
        $this->assertSame(['Aanvraag nog niet afgehandeld: SH-1001'], $source->blockers('jan@example.nl'));

        $inquiry->forceFill(['status' => 'afgehandeld'])->save();
        $this->assertSame([], $source->blockers('jan@example.nl'));
        $this->assertSame(['inquiry_messages' => 0, 'inquiries' => 1], $source->anonymize('jan@example.nl'));
        $this->assertSame([$other->id], Inquiry::query()->pluck('id')->all());
    }

    public function test_a_guest_is_also_found_when_staff_linked_another_customer(): void
    {
        $customer = new Customer;
        $customer->forceFill(['name' => 'Tuin BV', 'email' => 'kantoor@example.nl'])->save();
        $this->receive()->forceFill(['customer_id' => $customer->id, 'status' => 'afgehandeld'])->save();
        $this->assertSame(['inquiry_messages' => 0, 'inquiries' => 1], app(GuestInquiryData::class)->anonymize('jan@example.nl'));
    }

    public function test_only_what_was_closed_a_year_ago_is_removed(): void
    {
        $open = $this->receive();
        $open->forceFill(['created_at' => now()->subYears(3)])->save();
        $recent = $this->receive();
        $recent->forceFill(['status' => 'afgehandeld', 'closed_at' => now()->subMonths(11)])->save();
        $this->receive()->forceFill(['status' => 'afgehandeld', 'closed_at' => now()->subMonths(13)])->save();

        $this->assertSame(1, app(Inquiries::class)->prune());
        $this->assertEqualsCanonicalizing([$open->id, $recent->id], Inquiry::query()->pluck('id')->all());
    }
}
