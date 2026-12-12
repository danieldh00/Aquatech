<?php

namespace Tests\Feature\Domains\Klanten;

use App\Domains\Klanten\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
        $this->postJson('/api/customers/bulk', ['action' => 'delete', 'ids' => [Str::uuid()->toString()]])->assertUnprocessable()->assertJsonValidationErrors('action');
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

    private function customer(string $name): Customer
    {
        $customer = new Customer;
        $customer->forceFill(['name' => $name])->save();

        return $customer;
    }
}
