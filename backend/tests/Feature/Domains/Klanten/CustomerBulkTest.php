<?php

namespace Tests\Feature\Domains\Klanten;

use App\Domains\Audit\AuditEntry;
use App\Domains\Klanten\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class CustomerBulkTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_gets_401(): void
    {
        $this->postJson('/api/customers/bulk', ['action' => 'archive', 'ids' => [Str::uuid()->toString()]])->assertUnauthorized();
    }

    public function test_user_without_klanten_gets_403(): void
    {
        $this->actingAs(User::factory()->withRole('picker')->create())
            ->postJson('/api/customers/bulk', ['action' => 'archive', 'ids' => [Str::uuid()->toString()]])->assertForbidden();
    }

    public function test_wrong_body_gives_422(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());

        $this->postJson('/api/customers/bulk', ['ids' => [Str::uuid()->toString()]])->assertUnprocessable()->assertJsonValidationErrors('action');
        $this->postJson('/api/customers/bulk', ['action' => 'wissen', 'ids' => [Str::uuid()->toString()]])->assertUnprocessable()->assertJsonValidationErrors('action');
        $this->postJson('/api/customers/bulk', ['action' => 'delete', 'ids' => [Str::uuid()->toString()]])->assertUnprocessable()->assertJsonValidationErrors('action');
        $this->postJson('/api/customers/bulk-delete', ['ids' => [Str::uuid()->toString()]])->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->postJson('/api/customers/bulk', ['action' => 'archive', 'ids' => []])->assertUnprocessable()->assertJsonValidationErrors('ids');
        $this->postJson('/api/customers/bulk', ['action' => 'archive', 'ids' => ['geen-uuid']])->assertUnprocessable()->assertJsonValidationErrors('ids.0');
    }

    public function test_archive_and_restore_many(): void
    {
        $first = $this->customer('Jan Jansen');
        $second = $this->customer('Piet Pieters');
        $this->actingAs(User::factory()->withRole('installateur')->create());

        $this->postJson('/api/customers/bulk', ['action' => 'archive', 'ids' => [$first->id, $second->id]])
            ->assertOk()->assertJson(['action' => 'archive', 'done' => 2, 'blocked' => []]);
        $this->assertTrue(Customer::query()->findOrFail($first->id)->isArchived());

        $this->postJson('/api/customers/bulk', ['action' => 'restore', 'ids' => [$first->id, $second->id]])
            ->assertOk()->assertJson(['action' => 'restore', 'done' => 2]);
        $this->assertFalse(Customer::query()->findOrFail($second->id)->isArchived());
    }

    public function test_unknown_id_is_reported_not_failed(): void
    {
        $known = $this->customer('Jan Jansen');
        $unknown = Str::uuid()->toString();
        $this->actingAs(User::factory()->withRole('installateur')->create());

        $response = $this->postJson('/api/customers/bulk', ['action' => 'archive', 'ids' => [$known->id, $unknown]])->assertOk();

        $response->assertJsonPath('done', 1)->assertJsonPath('blocked.0.id', $unknown);
    }

    public function test_anonymized_customer_cannot_be_restored(): void
    {
        $customer = $this->customer('Verwijderde persoon');
        $customer->forceFill(['archived_at' => now(), 'anonymized_at' => now()])->save();
        $this->actingAs(User::factory()->withRole('installateur')->create());

        $this->postJson('/api/customers/bulk', ['action' => 'restore', 'ids' => [$customer->id]])
            ->assertOk()->assertJsonPath('done', 0)->assertJsonPath('blocked.0.id', $customer->id);
        $this->assertTrue(Customer::query()->findOrFail($customer->id)->isArchived());
    }

    public function test_delete_is_for_administrators_with_the_password(): void
    {
        $customer = $this->customer('Jan Jansen');

        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->postJson('/api/customers/bulk-delete', ['ids' => [$customer->id], 'password' => 'password'])->assertForbidden();

        $this->actingAs(User::factory()->admin()->create());
        $this->postJson('/api/customers/bulk-delete', ['ids' => [$customer->id], 'password' => 'fout'])
            ->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->assertNotNull(Customer::query()->find($customer->id));
    }

    public function test_delete_removes_customers_without_documents_and_keeps_the_rest(): void
    {
        $clean = $this->customer('Jan Jansen');
        $withPlan = $this->customer('Piet Pieters');
        $withLogin = $this->customer('Klaas Klaassen');
        $withLogin->forceFill(['user_id' => User::factory()->create()->id])->save();
        DB::table('plans')->insert([
            'id' => Str::uuid()->toString(), 'tenant_id' => $withPlan->tenant_id, 'customer_id' => $withPlan->id, 'title' => 'Tuin',
            'data' => '{}', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs(User::factory()->admin()->create());

        $response = $this->postJson('/api/customers/bulk-delete', ['ids' => [$clean->id, $withPlan->id, $withLogin->id], 'password' => 'password'])->assertOk();

        $response->assertJsonPath('done', 1)->assertJsonCount(2, 'blocked');
        $this->assertNull(Customer::query()->find($clean->id));
        $this->assertNotNull(Customer::query()->find($withPlan->id));
        $this->assertNotNull(Customer::query()->find($withLogin->id));
        $this->assertSame(1, DB::table('plans')->where('customer_id', $withPlan->id)->count());
    }

    public function test_a_customer_whose_debtor_has_a_visma_link_is_kept(): void
    {
        $customer = $this->customer('Jan Jansen');
        $debtor = Str::uuid()->toString();
        DB::table('debtors')->insert(['id' => $debtor, 'tenant_id' => $customer->tenant_id, 'number' => 1, 'name' => 'Jan Jansen', 'customer_id' => $customer->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('visma_customers')->insert(['id' => Str::uuid()->toString(), 'tenant_id' => $customer->tenant_id, 'debtor_id' => $debtor, 'visma_customer_id' => 'V1', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(User::factory()->admin()->create());

        $this->postJson('/api/customers/bulk-delete', ['ids' => [$customer->id], 'password' => 'password'])
            ->assertOk()->assertJsonPath('done', 0)->assertJsonPath('blocked.0.id', $customer->id);
        $this->assertNotNull(Customer::query()->find($customer->id));
    }

    public function test_a_debtor_without_documents_goes_with_the_customer_and_the_audit_keeps_the_ids(): void
    {
        $customer = $this->customer('Jan Jansen');
        DB::table('debtors')->insert(['id' => Str::uuid()->toString(), 'tenant_id' => $customer->tenant_id, 'number' => 1, 'name' => 'Jan Jansen', 'customer_id' => $customer->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(User::factory()->admin()->create());

        $this->postJson('/api/customers/bulk-delete', ['ids' => [$customer->id], 'password' => 'password'])->assertOk()->assertJsonPath('done', 1);

        $this->assertSame(0, DB::table('debtors')->where('customer_id', $customer->id)->count());
        $this->assertStringContainsString($customer->id, (string) json_encode(AuditEntry::query()->pluck('context')));
    }

    public function test_deleting_is_limited_to_five_attempts_per_quarter_of_an_hour(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $body = ['ids' => [Str::uuid()->toString()], 'password' => 'fout'];

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->postJson('/api/customers/bulk-delete', $body)->assertUnprocessable();
        }
        $this->postJson('/api/customers/bulk-delete', $body)->assertStatus(429);
    }

    private function customer(string $name): Customer
    {
        $customer = new Customer;
        $customer->forceFill(['name' => $name])->save();

        return $customer;
    }
}
