<?php

namespace Tests\Feature\Domains\Klanten;

use App\Domains\Audit\AuditEntry;
use App\Domains\Klanten\Customer;
use App\Domains\Klanten\Debtor;
use App\Domains\Settings\Settings;
use App\Domains\Webshop\Accounts\BusinessDecisionMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

final class CustomerCardTest extends TestCase
{
    use RefreshDatabase;

    /** What the faked VIES answers; a later Http::fake would not override the stub from setUp. */
    private bool $viesValid = true;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake(['ec.europa.eu/*' => fn () => Http::response($this->viesValid ? ['valid' => true, 'name' => 'TUIN BV'] : ['valid' => false])]);
    }

    public function test_routes_need_sign_in_and_the_right(): void
    {
        $customer = $this->customer();
        $this->getJson('/api/customers/'.$customer->id)->assertUnauthorized();
        $this->postJson('/api/customers', $this->input())->assertUnauthorized();

        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->getJson('/api/customers/'.$customer->id)->assertForbidden();
        $this->postJson('/api/customers', $this->input())->assertForbidden();
        $this->putJson('/api/customers/'.$customer->id, $this->input())->assertForbidden();
        $this->postJson('/api/customers/'.$customer->id.'/archive')->assertForbidden();
    }

    public function test_the_answer_to_a_business_request_clears_it_and_needs_beheer(): void
    {
        $approved = $this->customer(['business_requested_at' => now(), 'company_name' => 'Tuin BV', 'kvk_number' => '12345678']);
        $rejected = $this->customer(['name' => 'Piet Pieters', 'business_requested_at' => now()]);
        $request = fn (Customer $customer, string $decision) => $this->putJson('/api/customers/'.$customer->id, $this->input([
            'name' => $customer->name, 'customer_group' => $decision === 'approve' ? 'zakelijk' : 'particulier',
            'company_name' => $decision === 'approve' ? 'Tuin BV' : null, 'kvk_number' => $decision === 'approve' ? '12345678' : null,
            'business_decision' => $decision,
        ]));

        $this->actingAs(User::factory()->staff()->create());
        $request($approved, 'approve')->assertForbidden();
        $request($rejected, 'reject')->assertForbidden();

        $this->actingAs(User::factory()->admin()->create());
        $request($approved, 'approve')->assertOk()->assertJsonPath('customer.customer_group', 'zakelijk')->assertJsonPath('customer.business_requested', false);
        $request($rejected, 'reject')->assertOk()->assertJsonPath('customer.customer_group', 'particulier')->assertJsonPath('customer.business_requested', false);
        $this->assertNull($rejected->fresh()?->business_requested_at);
    }

    public function test_saving_a_customer_keeps_the_company_data_of_an_open_request(): void
    {
        $asked = ['company_name' => 'Tuin BV', 'kvk_number' => '12345678', 'vat_number' => 'NL001234567B01'];
        $customer = $this->customer(['business_requested_at' => now(), ...$asked]);

        $this->actingAs(User::factory()->staff()->create());
        $this->putJson('/api/customers/'.$customer->id, $this->input(['phone' => '0612345678']))->assertOk()->assertJsonPath('customer.business_requested', true);

        $customer->refresh();
        $this->assertSame('0612345678', $customer->phone);
        $this->assertSame($asked, $customer->only(array_keys($asked)));
    }

    public function test_the_answer_to_a_business_request_mails_the_customer_once(): void
    {
        Mail::fake();
        $settings = app(Settings::class);
        $settings->set('mailGraphTenantId', 'tuin.example');
        $settings->set('mailGraphClientId', '0193a1c2-7d4e-7f00-8a00-00000000c009');
        $settings->set('mailSender', 'winkel@example.nl');
        $settings->set('mailGraphSecret', 'geheim-van-graph');
        $asked = $this->customer(['email' => 'jan@example.nl', 'business_requested_at' => now(), 'company_name' => 'Tuin BV', 'kvk_number' => '12345678']);
        $refused = $this->customer(['name' => 'Piet Pieters', 'email' => 'piet@example.nl', 'business_requested_at' => now()]);
        $unasked = $this->customer(['name' => 'Kees Kuiper', 'email' => 'kees@example.nl']);
        $this->actingAs(User::factory()->admin()->create());

        $this->putJson('/api/customers/'.$asked->id, $this->input(['email' => 'jan@example.nl', 'customer_group' => 'zakelijk', 'company_name' => 'Tuin BV', 'kvk_number' => '12345678', 'business_decision' => 'approve']))->assertOk();
        $this->putJson('/api/customers/'.$refused->id, $this->input(['name' => 'Piet Pieters', 'email' => 'piet@example.nl', 'business_decision' => 'reject']))->assertOk();
        $this->putJson('/api/customers/'.$unasked->id, $this->input(['name' => 'Kees Kuiper', 'email' => 'kees@example.nl', 'business_decision' => 'reject']))->assertOk();
        // A second answer to the same (now closed) request sends nothing.
        $this->putJson('/api/customers/'.$asked->id, $this->input(['email' => 'jan@example.nl', 'customer_group' => 'zakelijk', 'company_name' => 'Tuin BV', 'kvk_number' => '12345678', 'business_decision' => 'approve']))->assertOk();

        Mail::assertQueued(BusinessDecisionMail::class, 2);
        Mail::assertQueued(BusinessDecisionMail::class, fn (BusinessDecisionMail $mail): bool => $mail->hasTo('jan@example.nl') && $mail->approved);
        Mail::assertQueued(BusinessDecisionMail::class, fn (BusinessDecisionMail $mail): bool => $mail->hasTo('piet@example.nl') && ! $mail->approved);
        $this->assertStringContainsString('goedgekeurd', (new BusinessDecisionMail('Jan', true))->render());
        $this->assertStringContainsString('niet kunnen goedkeuren', (new BusinessDecisionMail('Piet', false))->render());
    }

    public function test_unknown_customer_gives_404(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $id = (string) Str::uuid();

        $this->getJson('/api/customers/'.$id)->assertNotFound();
        $this->putJson('/api/customers/'.$id, $this->input())->assertNotFound();
        $this->postJson('/api/customers/'.$id.'/archive')->assertNotFound();
        $this->getJson('/api/customers/geen-uuid')->assertNotFound();
    }

    public function test_store_validates(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $this->customer(['email' => 'bezet@example.com']);

        $this->postJson('/api/customers', $this->input(['name' => '']))->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->postJson('/api/customers', $this->input(['email' => 'BEZET@example.com ']))->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->postJson('/api/customers', $this->input(['phone' => 'bel me']))->assertUnprocessable()->assertJsonValidationErrors('phone');
        $this->postJson('/api/customers', $this->input(['kvk_number' => '1234']))->assertUnprocessable()->assertJsonValidationErrors('kvk_number');
        $this->postJson('/api/customers', $this->input(['vat_number' => 'NL12']))->assertUnprocessable()->assertJsonValidationErrors('vat_number');
        $this->postJson('/api/customers', $this->input(['payment_days' => 400]))->assertUnprocessable()->assertJsonValidationErrors('payment_days');
        $this->postJson('/api/customers', $this->input(['document_language' => 'de']))->assertUnprocessable()->assertJsonValidationErrors('document_language');
        $this->postJson('/api/customers', $this->input(['customer_group' => 'zakelijk']))->assertUnprocessable()->assertJsonValidationErrors('company_name');
    }

    public function test_store_makes_a_customer_and_normalises_input(): void
    {
        $actor = User::factory()->staff()->create();

        $response = $this->actingAs($actor)->postJson('/api/customers', $this->input([
            'name' => '  Jan   Jansen ',
            'email' => ' Jan@Example.com',
            'kvk_number' => '1234.5678',
            'vat_number' => 'nl 123456789 b01',
            'payment_days' => 14,
        ]))->assertCreated();

        $response->assertJsonPath('customer.name', 'Jan Jansen')
            ->assertJsonPath('customer.email', 'jan@example.com')
            ->assertJsonPath('customer.kvk_number', '12345678')
            ->assertJsonPath('customer.vat_number', 'NL123456789B01')
            ->assertJsonPath('customer.vat_check.status', 'geldig')
            ->assertJsonPath('customer.vat_check.name', 'TUIN BV')
            ->assertJsonPath('customer.payment_days', 14)
            ->assertJsonPath('customer.login', 'geen');
        $this->assertSame(1, AuditEntry::query()->where('event', 'klanten.customer_created')->where('user_id', $actor->id)->count());
    }

    public function test_only_an_administrator_makes_a_business_customer(): void
    {
        $input = $this->input(['customer_group' => 'zakelijk', 'company_name' => 'Tuin BV']);

        $this->actingAs(User::factory()->staff()->create())->postJson('/api/customers', $input)->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->postJson('/api/customers', $input)
            ->assertCreated()->assertJsonPath('customer.customer_group', 'zakelijk');
    }

    public function test_show_gives_the_card_with_the_debtor_only_with_facturen(): void
    {
        $customer = $this->customer();
        $debtor = new Debtor;
        $debtor->forceFill(['number' => 1000, 'name' => 'Jan', 'customer_id' => $customer->id])->save();

        $this->actingAs(User::factory()->withRights('klanten.inzien')->create())->getJson('/api/customers/'.$customer->id)
            ->assertOk()->assertJsonPath('customer.id', $customer->id)->assertJsonPath('debtor', null)->assertJsonPath('may_manage', false);
        $this->actingAs(User::factory()->admin()->create())->getJson('/api/customers/'.$customer->id)
            ->assertOk()->assertJsonPath('debtor', ['id' => $debtor->id, 'number' => 1000])->assertJsonPath('may_manage', true);
    }

    public function test_update_changes_the_customer(): void
    {
        $customer = $this->customer();

        $this->actingAs(User::factory()->staff()->create())
            ->putJson('/api/customers/'.$customer->id, $this->input(['name' => 'Nieuwe naam', 'document_language' => 'en', 'reminders_off' => true]))
            ->assertOk()
            ->assertJsonPath('customer.name', 'Nieuwe naam')
            ->assertJsonPath('customer.document_language', 'en')
            ->assertJsonPath('customer.reminders_off', true);
    }

    public function test_group_and_wholesale_only_by_an_administrator(): void
    {
        $customer = $this->customer(['business_requested_at' => now()]);
        $business = $this->input(['customer_group' => 'zakelijk', 'company_name' => 'Tuin BV', 'wholesale' => true, 'wholesale_discount_bp' => 1250]);

        $this->actingAs(User::factory()->staff()->create())->putJson('/api/customers/'.$customer->id, $business)->assertForbidden();

        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/customers/'.$customer->id, [...$business, 'customer_group' => 'particulier'])
            ->assertUnprocessable()->assertJsonValidationErrors('wholesale');
        $this->putJson('/api/customers/'.$customer->id, [...$business, 'wholesale_discount_bp' => 5001])
            ->assertUnprocessable()->assertJsonValidationErrors('wholesale_discount_bp');
        $this->putJson('/api/customers/'.$customer->id, $business)->assertOk()
            ->assertJsonPath('customer.customer_group', 'zakelijk')
            ->assertJsonPath('customer.wholesale', true)
            ->assertJsonPath('customer.wholesale_discount_bp', 1250)
            ->assertJsonPath('customer.business_requested', false);
    }

    public function test_installer_may_save_a_business_customer_without_touching_the_prices(): void
    {
        $customer = $this->customer(['customer_group' => 'zakelijk', 'company_name' => 'Tuin BV', 'wholesale' => true, 'wholesale_discount_bp' => 500]);
        $input = $this->input(['name' => 'Andere naam', 'customer_group' => 'zakelijk', 'company_name' => 'Tuin BV', 'wholesale' => true, 'wholesale_discount_bp' => 500]);

        $this->actingAs(User::factory()->staff()->create())->putJson('/api/customers/'.$customer->id, $input)
            ->assertOk()->assertJsonPath('customer.name', 'Andere naam');
    }

    public function test_email_of_a_customer_with_login_changes_the_account_too(): void
    {
        $account = User::factory()->withRole('klant')->create(['email' => 'oud@example.com']);
        User::factory()->staff()->create(['email' => 'bezet@example.com']);
        $customer = $this->customer(['email' => 'oud@example.com', 'user_id' => $account->id]);

        $this->actingAs(User::factory()->staff()->create())
            ->putJson('/api/customers/'.$customer->id, $this->input(['email' => 'nieuw@example.com']))->assertForbidden();

        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/customers/'.$customer->id, $this->input(['email' => null]))->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->putJson('/api/customers/'.$customer->id, $this->input(['email' => 'bezet@example.com']))->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->putJson('/api/customers/'.$customer->id, $this->input(['email' => 'nieuw@example.com']))->assertOk();

        $this->assertSame('nieuw@example.com', $account->fresh()?->email);
    }

    public function test_changing_the_vat_number_checks_it_again(): void
    {
        $customer = $this->customer();
        $this->viesValid = false;

        $this->actingAs(User::factory()->staff()->create())
            ->putJson('/api/customers/'.$customer->id, $this->input(['vat_number' => 'BE0123456789']))
            ->assertOk()->assertJsonPath('customer.vat_check.status', 'ongeldig');

        Http::assertSent(fn (Request $request): bool => $request['countryCode'] === 'BE' && $request['vatNumber'] === '0123456789');
    }

    public function test_archive_and_restore(): void
    {
        $customer = $this->customer();
        $active = $this->customer(['name' => 'Met inlog', 'email' => 'login@example.com', 'user_id' => User::factory()->withRole('klant')->create()->id]);
        $this->actingAs(User::factory()->staff()->create());

        $this->postJson('/api/customers/'.$active->id.'/archive')->assertUnprocessable()->assertJsonValidationErrors('customer');

        $this->postJson('/api/customers/'.$customer->id.'/archive')->assertOk()->assertJsonPath('customer.archived', true);
        $this->putJson('/api/customers/'.$customer->id, $this->input())->assertUnprocessable()->assertJsonValidationErrors('customer');
        $this->postJson('/api/customers/'.$customer->id.'/restore')->assertOk()->assertJsonPath('customer.archived', false);
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    private function customer(array $fields = []): Customer
    {
        $customer = new Customer;
        $customer->forceFill(['name' => 'Jan Jansen', ...$fields])->save();

        return $customer;
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private function input(array $fields = []): array
    {
        return [
            'name' => 'Jan Jansen',
            'email' => null,
            'phone' => null,
            'address' => null,
            'customer_group' => 'particulier',
            'company_name' => null,
            'kvk_number' => null,
            'vat_number' => null,
            'payment_days' => null,
            'document_language' => 'nl',
            'wholesale' => false,
            'wholesale_discount_bp' => 0,
            'reminders_off' => false,
            ...$fields,
        ];
    }
}
