<?php

namespace Tests\Feature\Domains\PriceAgreements;

use App\Domains\Klanten\Customer;
use App\Domains\PriceAgreements\PriceGroup;
use App\Domains\PriceAgreements\PriceGroupRule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Domains\Webshop\WebshopTestHelpers;
use Tests\TestCase;

/**
 * Beheer > Prijsafspraken API (ADR 0150): default groups, add, rename, delete with moving customers, and the matrix.
 */
final class PriceGroupsApiTest extends TestCase
{
    use RefreshDatabase, WebshopTestHelpers;

    private function admin(): void
    {
        $this->actingAs(User::factory()->admin()->create());
    }

    private function group(string $name): PriceGroup
    {
        $found = PriceGroup::query()->where('name', $name)->first();
        $this->assertInstanceOf(PriceGroup::class, $found);

        return $found;
    }

    public function test_needs_login_and_right_beheer(): void
    {
        $this->getJson('/api/price-agreements')->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->getJson('/api/price-agreements')->assertForbidden();
        $this->postJson('/api/price-agreements/groups', ['name' => 'X'])->assertForbidden();
        $this->putJson('/api/price-agreements/rules', ['rules' => []])->assertForbidden();
    }

    public function test_default_groups_exist_with_customer_counts(): void
    {
        $this->customer('zakelijk', ['price_group_id' => $this->group('Installateur M')->id]);
        $this->admin();

        $response = $this->getJson('/api/price-agreements')->assertOk();

        /** @var list<array{name: string, customer_count: int}> $groups */
        $groups = $response->json('groups');
        $this->assertSame(['Basis', 'Installateur S', 'Installateur M', 'Installateur L', 'Groothandel'], array_column($groups, 'name'));
        $this->assertSame([0, 0, 1, 0, 0], array_column($groups, 'customer_count'));
        $this->assertSame([], $response->json('rules'));
    }

    public function test_add_and_rename_a_group_with_unique_name(): void
    {
        $this->admin();

        $this->postJson('/api/price-agreements/groups', ['name' => '  Installatieservice '])->assertCreated()
            ->assertJsonPath('groups.5.name', 'Installatieservice');
        $this->postJson('/api/price-agreements/groups', ['name' => 'basis'])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->postJson('/api/price-agreements/groups', ['name' => ''])->assertUnprocessable();

        $group = $this->group('Installatieservice');
        $this->patchJson("/api/price-agreements/groups/{$group->id}", ['name' => 'Groothandel'])->assertUnprocessable();
        // Renaming to the same name in another case is allowed for the group itself.
        $this->patchJson("/api/price-agreements/groups/{$group->id}", ['name' => 'INSTALLATIESERVICE'])->assertOk();
        $this->patchJson('/api/price-agreements/groups/'.Str::uuid(), ['name' => 'Nieuw'])->assertNotFound();
    }

    public function test_delete_asks_where_customers_go(): void
    {
        $small = $this->group('Installateur S');
        $medium = $this->group('Installateur M');
        $customer = $this->customer('zakelijk', ['price_group_id' => $small->id]);
        $this->admin();

        $this->deleteJson("/api/price-agreements/groups/{$small->id}")->assertUnprocessable()->assertJsonValidationErrors('move_to');
        $this->deleteJson("/api/price-agreements/groups/{$small->id}", ['move_to' => $small->id])->assertUnprocessable();
        $this->deleteJson("/api/price-agreements/groups/{$small->id}", ['move_to' => (string) Str::uuid()])->assertUnprocessable();

        $this->deleteJson("/api/price-agreements/groups/{$small->id}", ['move_to' => $medium->id])->assertOk();
        $this->assertSame($medium->id, DB::table('customers')->where('id', $customer->id)->value('price_group_id'));
        $this->assertNull(PriceGroup::query()->find($small->id));
        $this->deleteJson("/api/price-agreements/groups/{$small->id}")->assertNotFound();

        // Without customers no choice is needed; move_to null = no group.
        $this->deleteJson('/api/price-agreements/groups/'.$this->group('Groothandel')->id)->assertOk();
        $this->deleteJson("/api/price-agreements/groups/{$medium->id}", ['move_to' => null])->assertOk();
        $this->assertNull(DB::table('customers')->where('id', $customer->id)->value('price_group_id'));
    }

    public function test_matrix_replaces_all_rules(): void
    {
        $beregening = $this->category('Beregening');
        $sproeiers = $this->category('Sproeiers', $beregening);
        $basis = $this->group('Basis');
        $medium = $this->group('Installateur M');
        $this->admin();

        $this->putJson('/api/price-agreements/rules', ['rules' => [
            ['price_group_id' => $basis->id, 'category_id' => $beregening->id, 'adjustment_bp' => -500],
            ['price_group_id' => $medium->id, 'category_id' => $beregening->id, 'adjustment_bp' => -1500],
            ['price_group_id' => $medium->id, 'category_id' => $sproeiers->id, 'adjustment_bp' => 1000],
        ]])->assertOk()->assertJsonCount(3, 'rules');

        $this->putJson('/api/price-agreements/rules', ['rules' => [
            ['price_group_id' => $medium->id, 'category_id' => $sproeiers->id, 'adjustment_bp' => 0],
        ]])->assertOk()->assertJsonPath('rules.0.adjustment_bp', 0);
        $this->assertSame(1, PriceGroupRule::query()->count());
    }

    public function test_matrix_validates_groups_categories_bounds_and_duplicates(): void
    {
        $category = $this->category('Overig');
        $basis = $this->group('Basis');
        $this->admin();
        $rule = fn (array $fields): array => ['rules' => [['price_group_id' => $basis->id, 'category_id' => $category->id, 'adjustment_bp' => -500, ...$fields]]];

        $this->putJson('/api/price-agreements/rules', $rule(['adjustment_bp' => -9001]))->assertUnprocessable();
        $this->putJson('/api/price-agreements/rules', $rule(['adjustment_bp' => 10001]))->assertUnprocessable();
        $this->putJson('/api/price-agreements/rules', $rule(['price_group_id' => (string) Str::uuid()]))->assertJsonValidationErrors('rules.0.price_group_id');
        $this->putJson('/api/price-agreements/rules', $rule(['category_id' => (string) Str::uuid()]))->assertJsonValidationErrors('rules.0.category_id');
        $double = $rule([]);
        $double['rules'][] = $double['rules'][0];
        $this->putJson('/api/price-agreements/rules', $double)->assertJsonValidationErrors('rules.1.category_id');
        $this->putJson('/api/price-agreements/rules', $rule(['extra' => 1]))->assertUnprocessable();
    }

    public function test_the_wholesale_mark_follows_the_group_when_it_is_deleted_or_renamed(): void
    {
        $wholesale = $this->group('Groothandel');
        $small = $this->group('Installateur S');
        $customer = $this->customer('zakelijk', ['price_group_id' => $wholesale->id, 'wholesale' => true]);
        $byHand = $this->customer('zakelijk', ['price_group_id' => $this->group('Basis')->id, 'wholesale' => true]);
        $mark = static fn (Customer $of): bool => Customer::query()->findOrFail($of->id)->wholesale;
        $this->admin();

        $this->deleteJson("/api/price-agreements/groups/{$wholesale->id}", ['move_to' => $small->id])->assertOk();
        $this->assertFalse($mark($customer));

        $this->patchJson("/api/price-agreements/groups/{$small->id}", ['name' => 'Groothandel 15%'])->assertOk();
        $this->assertTrue($mark($customer));
        $this->patchJson("/api/price-agreements/groups/{$small->id}", ['name' => 'Installateur S'])->assertOk();
        $this->assertFalse($mark($customer));

        // A mark set by hand stays when the kind of group does not change.
        $this->deleteJson('/api/price-agreements/groups/'.$this->group('Basis')->id, ['move_to' => $small->id])->assertOk();
        $this->assertTrue($mark($byHand));
    }

    public function test_a_matrix_that_changed_after_the_page_loaded_is_not_overwritten(): void
    {
        // Melding: TAK-0525 (D-037).
        $category = $this->category('Beregening');
        $basis = $this->group('Basis');
        $medium = $this->group('Installateur M');
        $this->admin();
        $rule = static fn (PriceGroup $group, int $bp): array => ['price_group_id' => $group->id, 'category_id' => $category->id, 'adjustment_bp' => $bp];
        $version = $this->getJson('/api/price-agreements')->assertOk()->json('version');

        $saved = $this->putJson('/api/price-agreements/rules', ['version' => $version, 'rules' => [$rule($medium, -2500)]])->assertOk();
        $this->putJson('/api/price-agreements/rules', ['version' => $version, 'rules' => [$rule($basis, -500)]])->assertStatus(409)->assertJsonPath('code', 'changed');
        $this->assertSame([-2500], PriceGroupRule::query()->pluck('adjustment_bp')->all());

        // The same matrix keeps its version, whoever saved it.
        $again = $this->putJson('/api/price-agreements/rules', ['version' => $saved->json('version'), 'rules' => [$rule($medium, -2500)]])->assertOk();
        $this->assertSame($saved->json('version'), $again->json('version'));
        $this->putJson('/api/price-agreements/rules', ['version' => $again->json('version'), 'rules' => [$rule($medium, -2500), $rule($basis, -500)]])->assertOk()->assertJsonCount(2, 'rules');
    }
}
