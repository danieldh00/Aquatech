<?php

namespace Tests\Feature\Domains\Articles;

use App\Domains\Articles\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Categories (five levels), brands, kinds and units.
 */
final class CatalogueManagementTest extends TestCase
{
    use ArticleTestHelpers, RefreshDatabase;

    public function test_guest_401_and_without_voorraad_403(): void
    {
        $id = (string) Str::uuid7();
        $this->postJson('/api/articles/categories', ['name' => 'X'])->assertUnauthorized();
        $this->deleteJson("/api/articles/brands/{$id}")->assertUnauthorized();

        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->postJson('/api/articles/categories', ['name' => 'X'])->assertForbidden();
        $this->postJson('/api/articles/kinds', ['code' => 'K', 'name' => 'K'])->assertForbidden();
        $this->deleteJson("/api/articles/units/{$id}")->assertForbidden();
    }

    public function test_unknown_ids_are_404(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $id = (string) Str::uuid7();

        $this->putJson("/api/articles/categories/{$id}", ['name' => 'X'])->assertNotFound();
        $this->deleteJson("/api/articles/brands/{$id}")->assertNotFound();
        $this->putJson("/api/articles/kinds/{$id}", ['name' => 'X'])->assertNotFound();
        $this->deleteJson("/api/articles/units/{$id}")->assertNotFound();
    }

    public function test_categories_have_five_levels_at_most(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());

        $root = $this->idOf($this->postJson('/api/articles/categories', ['name' => 'Beregening'])->assertCreated());
        $second = $this->idOf($this->postJson('/api/articles/categories', ['name' => 'Sproeiers', 'parent_id' => $root])->assertCreated());
        $third = $this->idOf($this->postJson('/api/articles/categories', ['name' => 'Pop-up', 'parent_id' => $second])->assertCreated());
        $this->assertSame(3, Category::query()->findOrFail($third)->level);

        // Five levels since TAK-0140, so the webshop menu fits.
        $fourth = $this->idOf($this->postJson('/api/articles/categories', ['name' => 'Rotors', 'parent_id' => $third])->assertCreated());
        $fifth = $this->idOf($this->postJson('/api/articles/categories', ['name' => 'Hunter', 'parent_id' => $fourth])->assertCreated());
        $this->assertSame(5, Category::query()->findOrFail($fifth)->level);
        $this->postJson('/api/articles/categories', ['name' => 'Te diep', 'parent_id' => $fifth])->assertUnprocessable()->assertJsonValidationErrors('parent_id');
        $this->deleteJson("/api/articles/categories/{$fifth}")->assertNoContent();
        $this->deleteJson("/api/articles/categories/{$fourth}")->assertNoContent();
        $this->postJson('/api/articles/categories', ['name' => 'sproeiers', 'parent_id' => $root])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->postJson('/api/articles/categories', [])->assertUnprocessable()->assertJsonValidationErrors('name');

        // Moving stays within the level; a main category does not move.
        $other = $this->idOf($this->postJson('/api/articles/categories', ['name' => 'Pompen'])->assertCreated());
        $this->putJson("/api/articles/categories/{$second}", ['name' => 'Sproeiers', 'parent_id' => $other])->assertOk();
        $this->putJson("/api/articles/categories/{$second}", ['name' => 'Sproeiers', 'parent_id' => $third])->assertUnprocessable();
        $this->putJson("/api/articles/categories/{$root}", ['name' => 'Beregening', 'parent_id' => $other])->assertUnprocessable();
        $this->putJson("/api/articles/categories/{$third}", ['name' => 'Pop-up', 'parent_id' => $second, 'archived' => true])->assertOk();

        $this->deleteJson("/api/articles/categories/{$second}")->assertUnprocessable()->assertJsonValidationErrors('category');
        $this->deleteJson("/api/articles/categories/{$third}")->assertNoContent();
    }

    public function test_brands_and_kinds_keep_their_code(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());

        $brand = $this->idOf($this->postJson('/api/articles/brands', ['code' => 'ud', 'name' => 'Unidrain'])->assertCreated());
        $this->postJson('/api/articles/brands', ['code' => 'UD', 'name' => 'Dubbel'])->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->postJson('/api/articles/brands', ['code' => '1A', 'name' => 'Fout'])->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->putJson("/api/articles/brands/{$brand}", ['code' => 'XX', 'name' => 'Nieuw'])->assertUnprocessable()->assertJsonValidationErrors('code');

        $kind = $this->idOf($this->postJson('/api/articles/kinds', ['code' => 'KBI', 'name' => 'Koppeling', 'brand_id' => $brand])->assertCreated());
        $this->postJson('/api/articles/kinds', ['code' => 'KBI', 'name' => 'Zonder merk'])->assertCreated();
        $this->postJson('/api/articles/kinds', ['code' => 'KBI', 'name' => 'Dubbel', 'brand_id' => $brand])->assertUnprocessable()->assertJsonValidationErrors('code');

        $this->deleteJson("/api/articles/brands/{$brand}")->assertUnprocessable()->assertJsonValidationErrors('brand');
        $this->putJson("/api/articles/kinds/{$kind}", ['name' => 'Koppeling binnendraad', 'archived' => true])->assertOk();
        /** @var list<array<string, mixed>> $kinds */
        $kinds = $this->getJson('/api/articles/catalogue')->assertOk()->json('kinds');
        $this->assertTrue(array_column($kinds, 'archived', 'id')[$kind]);
        $this->deleteJson("/api/articles/kinds/{$kind}")->assertNoContent();
    }

    public function test_units_can_be_added_and_removed_when_unused(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());

        $unit = $this->idOf($this->postJson('/api/articles/units', ['name' => 'pallet'])->assertCreated());
        $this->postJson('/api/articles/units', ['name' => 'Pallet'])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->postJson('/api/articles', $this->articleInput(['unit' => 'pallet']))->assertCreated();
        $this->deleteJson("/api/articles/units/{$unit}")->assertUnprocessable()->assertJsonValidationErrors('unit');
    }
}
