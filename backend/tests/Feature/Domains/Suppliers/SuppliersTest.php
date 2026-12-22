<?php

namespace Tests\Feature\Domains\Suppliers;

use App\Domains\Audit\AuditEntry;
use App\Domains\Suppliers\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

final class SuppliersTest extends TestCase
{
    use RefreshDatabase;

    private const array SUPPLIER = [
        'name' => 'Bosta Beregening',
        'code' => 'BOS',
        'email' => 'inkoop@bosta.example',
        'order_email' => 'bestel@bosta.example',
        'country' => 'Nederland',
        'currency' => 'EUR',
        'payment_days' => 30,
        'franco_amount_cents' => 50000,
        'default_discount_pct' => 12.5,
        'iban' => 'nl91 abna 0417 1643 00',
        'contacts' => [
            ['name' => 'Piet Inkoop', 'role' => 'inkoop', 'email' => 'piet@bosta.example', 'phone' => '0201234567', 'mobile' => '0612345678'],
        ],
    ];

    public function test_guest_gets_401(): void
    {
        $id = (string) Str::uuid7();

        $this->getJson('/api/suppliers')->assertUnauthorized();
        $this->postJson('/api/suppliers', self::SUPPLIER)->assertUnauthorized();
        $this->getJson("/api/suppliers/{$id}")->assertUnauthorized();
        $this->putJson("/api/suppliers/{$id}", self::SUPPLIER)->assertUnauthorized();
        $this->deleteJson("/api/suppliers/{$id}")->assertUnauthorized();
    }

    public function test_user_without_inkoop_gets_403_also_for_an_unknown_id(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $id = (string) Str::uuid7();

        // The list has names only and fills the supplier filter of the articles.
        $this->getJson('/api/suppliers')->assertOk();
        $this->postJson('/api/suppliers', self::SUPPLIER)->assertForbidden();
        $this->getJson("/api/suppliers/{$id}")->assertForbidden();
        $this->postJson("/api/suppliers/{$id}/archive")->assertForbidden();
        $this->postJson("/api/suppliers/{$id}/vat-check")->assertForbidden();
        $this->getJson('/api/suppliers/vat-lookup?vat_number=BE0123456789')->assertForbidden();
        $this->deleteJson("/api/suppliers/{$id}")->assertForbidden();
    }

    public function test_without_inkoop_the_list_has_names_only_and_searches_only_those(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->postJson('/api/suppliers', [...self::SUPPLIER, 'code' => 'ZZCODE'])->assertCreated()->json('id');

        $this->actingAs(User::factory()->staff()->create());
        $this->getJson('/api/suppliers')->assertOk()->assertExactJson(['data' => [['id' => $id, 'name' => self::SUPPLIER['name'], 'archived' => false]], 'total' => 1, 'page' => 1, 'per_page' => 50]);
        $this->getJson('/api/suppliers?q=Bosta')->assertOk()->assertJsonPath('total', 1);
        // The supplier code: a hit would confirm it.
        $this->getJson('/api/suppliers?q=ZZCODE')->assertOk()->assertJsonPath('total', 0);
    }

    public function test_unknown_supplier_is_404(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = (string) Str::uuid7();

        $this->getJson("/api/suppliers/{$id}")->assertNotFound();
        $this->putJson("/api/suppliers/{$id}", self::SUPPLIER)->assertNotFound();
        $this->postJson("/api/suppliers/{$id}/archive")->assertNotFound();
        $this->deleteJson("/api/suppliers/{$id}")->assertNotFound();
    }

    public function test_store_and_show_with_contacts(): void
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user);

        $id = $this->idOf($this->postJson('/api/suppliers', self::SUPPLIER)
            ->assertCreated()
            ->assertJsonPath('name', 'Bosta Beregening')
            ->assertJsonPath('country', 'Nederland')
            ->assertJsonPath('iban', 'NL91ABNA0417164300')
            ->assertJsonPath('default_discount_pct', '12.50')
            ->assertJsonPath('contacts.0.name', 'Piet Inkoop'));

        $this->getJson("/api/suppliers/{$id}")->assertOk()->assertJsonPath('franco_amount_cents', 50000)->assertJsonCount(1, 'contacts');
        $this->assertTrue(AuditEntry::query()->where('event', 'suppliers.created')->where('user_id', $user->id)->exists());
    }

    public function test_a_new_supplier_gets_the_next_free_code_and_codes_stay_unique(): void
    {
        // Melding: TAK-0054: L0001 and L0002 exist (one typed by hand), the next one is L0003.
        $this->actingAs(User::factory()->withRights('inkoop.bewerken')->create());
        $input = static fn (string $name, string $code = ''): array => [...self::SUPPLIER, 'name' => $name, 'code' => $code, 'contacts' => []];
        $this->postJson('/api/suppliers', $input('Jilin Yicheng'))->assertCreated()->assertJsonPath('code', 'L0001');
        Supplier::query()->create([...Supplier::query()->firstOrFail()->only(['order_email', 'country', 'currency']), 'name' => 'Teruplast', 'code' => 'L0002']);
        $this->postJson('/api/suppliers', $input('Derde'))->assertCreated()->assertJsonPath('code', 'L0003');

        // A code that exists (capitals do not matter) is refused; a code on a supplier is kept when it is left empty.
        $this->actingAs(User::factory()->admin()->create());
        $this->postJson('/api/suppliers', $input('Vijfde', 'l0002'))->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->postJson('/api/suppliers', $input('Zesde', 'EIGEN'))->assertCreated()->assertJsonPath('code', 'EIGEN');
        $this->postJson('/api/suppliers', $input('Zevende'))->assertCreated()->assertJsonPath('code', 'L0004');
        $third = Supplier::query()->where('name', 'Derde')->firstOrFail();
        $this->putJson("/api/suppliers/{$third->id}", $input('Derde', ''))->assertOk()->assertJsonPath('code', 'L0003');
        $this->putJson("/api/suppliers/{$third->id}", $input('Derde', 'L0001'))->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->putJson("/api/suppliers/{$third->id}", $input('Derde', 'L0099'))->assertOk()->assertJsonPath('code', 'L0099');
    }

    public function test_the_financial_and_delivery_terms_are_saved_and_checked(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $terms = [
            'pickup_address' => 'Industrieweg 1, Nunspeet', 'bank' => 'ING', 'bic' => 'INGBNL2A', 'creditor_no' => 'C-77', 'currency' => 'usd',
            'prepayment' => true, 'deposit_pct' => 30, 'production_days' => 10, 'transport_days' => 21, 'incoterm' => 'FOB', 'discount_note' => '40% op alles',
        ];

        $id = $this->idOf($this->postJson('/api/suppliers', [...self::SUPPLIER, ...$terms])->assertCreated()
            ->assertJsonPath('currency', 'USD')->assertJsonPath('prepayment', true)->assertJsonPath('deposit_pct', '30.00'));
        $this->getJson("/api/suppliers/{$id}")->assertOk()->assertJsonPath('incoterm', 'FOB')->assertJsonPath('production_days', 10)
            ->assertJsonPath('transport_days', 21)->assertJsonPath('bank', 'ING')->assertJsonPath('discount_note', '40% op alles');

        $this->putJson("/api/suppliers/{$id}", [...self::SUPPLIER, 'incoterm' => ''])->assertOk()
            ->assertJsonPath('incoterm', '')->assertJsonPath('currency', 'EUR')->assertJsonPath('prepayment', false)->assertJsonPath('production_days', null);
        $this->putJson("/api/suppliers/{$id}", [...self::SUPPLIER, 'incoterm' => 'XXX'])->assertUnprocessable()->assertJsonValidationErrors('incoterm');
        $this->putJson("/api/suppliers/{$id}", [...self::SUPPLIER, 'deposit_pct' => 101])->assertUnprocessable()->assertJsonValidationErrors('deposit_pct');
        $this->putJson("/api/suppliers/{$id}", [...self::SUPPLIER, 'transport_days' => 400])->assertUnprocessable()->assertJsonValidationErrors('transport_days');
    }

    public function test_country_currency_and_order_email_are_required_and_contacts_keep_both_numbers(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        foreach (['country', 'currency', 'order_email'] as $field) {
            $input = self::SUPPLIER;
            unset($input[$field]);
            $this->postJson('/api/suppliers', $input)->assertUnprocessable()->assertJsonValidationErrors($field);
            $this->postJson('/api/suppliers', [...self::SUPPLIER, $field => ''])->assertUnprocessable()->assertJsonValidationErrors($field);
        }

        $id = $this->idOf($this->postJson('/api/suppliers', [
            ...self::SUPPLIER,
            'contacts' => [['name' => 'Lotte Logistiek', 'role' => 'logistiek', 'phone' => '0201234567', 'mobile' => '0698765432']],
        ])->assertCreated()
            ->assertJsonPath('contacts.0.role', 'logistiek')
            ->assertJsonPath('contacts.0.phone', '0201234567')
            ->assertJsonPath('contacts.0.mobile', '0698765432'));

        $this->putJson("/api/suppliers/{$id}", [...self::SUPPLIER, 'order_email' => ''])
            ->assertUnprocessable()->assertJsonValidationErrors('order_email');
    }

    public function test_an_older_supplier_without_these_fields_can_still_be_saved_by_a_partial_update(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->idOf($this->postJson('/api/suppliers', self::SUPPLIER)->assertCreated());
        Supplier::query()->whereKey($id)->update(['order_email' => '']);

        $this->putJson("/api/suppliers/{$id}", ['name' => 'Bosta Beregening', 'city' => 'Ede'])->assertOk()->assertJsonPath('city', 'Ede');
    }

    public function test_store_rejects_wrong_input_with_422(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->postJson('/api/suppliers', self::SUPPLIER)->assertCreated();

        $this->postJson('/api/suppliers', [])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->postJson('/api/suppliers', [...self::SUPPLIER, 'name' => 'bosta beregening'])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->postJson('/api/suppliers', [...self::SUPPLIER, 'name' => 'Ander', 'email' => 'geen-adres'])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->postJson('/api/suppliers', [...self::SUPPLIER, 'name' => 'Ander', 'payment_days' => 400])
            ->assertUnprocessable()->assertJsonValidationErrors('payment_days');
        $this->postJson('/api/suppliers', [...self::SUPPLIER, 'name' => 'Ander', 'contacts' => [['name' => 'X', 'role' => 'baas']]])
            ->assertUnprocessable()->assertJsonValidationErrors('contacts.0.role');
    }

    public function test_update_replaces_contacts_and_keeps_its_own_name(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->idOf($this->postJson('/api/suppliers', self::SUPPLIER));

        $this->putJson("/api/suppliers/{$id}", [...self::SUPPLIER, 'city' => 'Ede', 'contacts' => []])
            ->assertOk()
            ->assertJsonPath('city', 'Ede')
            ->assertJsonCount(0, 'contacts');
    }

    public function test_list_searches_filters_and_pages_without_query_per_row(): void
    {
        $this->actingAs(User::factory()->withRights('inkoop.bewerken')->create());
        foreach (['Alfa', 'Beta', 'Gamma'] as $name) {
            $this->postJson('/api/suppliers', [...self::SUPPLIER, 'name' => $name, 'code' => '', 'contacts' => []])->assertCreated();
        }
        $gamma = Supplier::query()->where('name', 'Gamma')->firstOrFail();
        $this->postJson("/api/suppliers/{$gamma->id}/archive")->assertOk()->assertJsonPath('archived', true);

        $this->getJson('/api/suppliers')->assertOk()->assertJsonPath('total', 2)->assertJsonPath('data.0.name', 'Alfa');
        $this->getJson('/api/suppliers?status=archief')->assertOk()->assertJsonPath('total', 1);
        $this->getJson('/api/suppliers?q=bet')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.name', 'Beta');
        $this->getJson('/api/suppliers?status=weg')->assertUnprocessable();

        $queries = 0;
        DB::listen(function () use (&$queries): void {
            $queries++;
        });
        $this->getJson('/api/suppliers?per_page=1')->assertOk()->assertJsonCount(1, 'data');
        // Role of the user, count and page.
        $this->assertLessThanOrEqual(3, $queries);

        $this->postJson("/api/suppliers/{$gamma->id}/restore")->assertOk()->assertJsonPath('archived', false);
    }

    public function test_delete_removes_an_unused_supplier(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->idOf($this->postJson('/api/suppliers', self::SUPPLIER));

        $this->deleteJson("/api/suppliers/{$id}")->assertNoContent();
        $this->assertSame(0, Supplier::query()->count());
    }

    public function test_vat_check_keeps_status_name_and_moment(): void
    {
        // First answer: valid; second: VIES is down.
        Http::fake(['ec.europa.eu/*' => Http::sequence()->push(['valid' => true, 'name' => 'BOSTA BV'])->push('storing', 503)]);
        $this->actingAs(User::factory()->withRights('inkoop.bewerken')->create());
        $without = $this->idOf($this->postJson('/api/suppliers', self::SUPPLIER));
        $with = $this->idOf($this->postJson('/api/suppliers', [...self::SUPPLIER, 'name' => 'Met btw', 'code' => '', 'vat_no' => 'be 0123.456.789', 'contacts' => []]));

        $this->postJson("/api/suppliers/{$without}/vat-check")->assertUnprocessable()->assertJsonValidationErrors('vat_no');
        $this->postJson('/api/suppliers/'.(string) Str::uuid7().'/vat-check')->assertNotFound();
        $this->postJson("/api/suppliers/{$with}/vat-check")->assertOk()
            ->assertJsonPath('vat_status', 'geldig')
            ->assertJsonPath('vat_name', 'BOSTA BV');
        $this->getJson("/api/suppliers/{$with}")->assertJsonPath('vat_status', 'geldig')->assertJsonPath('vat_checked_at', fn ($value) => is_string($value));

        // A changed number was not checked yet: the old result goes.
        $this->putJson("/api/suppliers/{$with}", ['name' => 'Met btw', 'code' => '', 'vat_no' => 'BE0987654321'])->assertOk()
            ->assertJsonPath('vat_status', null)->assertJsonPath('vat_name', null);

        // VIES down is a result, not an error.
        $this->postJson("/api/suppliers/{$with}/vat-check")->assertOk()->assertJsonPath('vat_status', 'onbereikbaar');
    }

    public function test_vat_lookup_for_a_new_supplier_gives_name_and_address_and_writes_nothing(): void
    {
        Http::fake(['ec.europa.eu/*' => Http::sequence()->push(['valid' => true, 'name' => 'BOSTA BV', 'address' => "Industrieweg 1\n1234 AB  STAD"])->push(['valid' => true, 'name' => '---', 'address' => '---'])]);
        $this->getJson('/api/suppliers/vat-lookup?vat_number=BE0123456789')->assertUnauthorized();
        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/suppliers/vat-lookup')->assertUnprocessable()->assertJsonValidationErrors('vat_number');
        $this->getJson('/api/suppliers/vat-lookup?vat_number=onzin')->assertUnprocessable();

        $this->getJson('/api/suppliers/vat-lookup?vat_number=be 0123.456.789')->assertOk()
            ->assertJsonPath('status', 'geldig')
            ->assertJsonPath('name', 'BOSTA BV')
            ->assertJsonPath('address', 'Industrieweg 1, 1234 AB  STAD');
        $this->getJson('/api/suppliers/vat-lookup?vat_number=BE0123456789')->assertOk()
            ->assertJsonPath('name', null)->assertJsonPath('address', null);
        $this->assertSame(0, Supplier::query()->count());
    }

    /**
     * @param  TestResponse<Response>  $response
     */
    private function idOf(TestResponse $response): string
    {
        $id = $response->json('id');
        $this->assertIsString($id);

        return $id;
    }
}
