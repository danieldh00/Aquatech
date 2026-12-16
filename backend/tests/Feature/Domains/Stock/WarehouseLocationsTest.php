<?php

namespace Tests\Feature\Domains\Stock;

use App\Domains\Articles\ArticlePackaging;
use App\Domains\Stock\StockLevel;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Domains\Webshop\WebshopTestHelpers;
use Tests\TestCase;

/**
 * Beheer > Locaties (Melding: TAK-0049): codes in walking-route order, renaming that moves articles along, and no
 * deleting of a code in use.
 */
final class WarehouseLocationsTest extends TestCase
{
    use RefreshDatabase, StockTestHelpers, WebshopTestHelpers;

    public function test_reading_needs_voorraad_and_changing_needs_beheer(): void
    {
        $this->getJson('/api/stock/locations')->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->getJson('/api/stock/locations')->assertOk();
        $this->postJson('/api/stock/locations', ['code' => '40C-1'])->assertForbidden();
        $this->putJson('/api/stock/locations/order', ['ids' => []])->assertForbidden();
    }

    public function test_codes_are_added_in_order_checked_and_reordered(): void
    {
        $this->actingAs(User::factory()->withRole('beheerder')->create());
        $this->postJson('/api/stock/locations', ['code' => '40C-1'])->assertCreated();
        $this->postJson('/api/stock/locations', ['code' => '40c-1'])->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->postJson('/api/stock/locations', ['code' => ' '])->assertUnprocessable()->assertJsonValidationErrors('code');
        $list = $this->postJson('/api/stock/locations', ['code' => '20C-1'])->assertCreated()->assertJsonPath('data.1.code', '20C-1')->json('data');
        /** @var list<array{id: string}> $list */

        $this->putJson('/api/stock/locations/order', ['ids' => [$list[1]['id'], $list[0]['id']]])->assertOk()
            ->assertJsonPath('data.0.code', '20C-1')->assertJsonPath('data.1.code', '40C-1');
    }

    public function test_renaming_moves_articles_and_packagings_and_deleting_is_refused_while_in_use(): void
    {
        $this->actingAs(User::factory()->withRole('beheerder')->create());
        $article = $this->article('GRA-1');
        StockLevel::query()->create(['article_id' => $article->id, 'on_hand' => '0', 'min_qty' => '0', 'location' => '40C-3']);
        $this->packaging($article, 'DOOS', 5, ['location' => '40C-3']);
        $id = $this->postJson('/api/stock/locations', ['code' => '40C-3'])->assertCreated()->json('data.0.id');
        $this->assertIsString($id);
        $this->getJson('/api/stock/locations')->assertJsonPath('data.0.in_use', 2);

        $this->deleteJson("/api/stock/locations/{$id}")->assertUnprocessable()->assertJsonValidationErrors('code');

        $this->putJson("/api/stock/locations/{$id}", ['code' => '40C-4'])->assertOk()->assertJsonPath('data.0.code', '40C-4')->assertJsonPath('data.0.in_use', 2);
        $this->assertSame('40C-4', StockLevel::query()->where('article_id', $article->id)->value('location'));
        $this->assertSame('40C-4', ArticlePackaging::query()->where('article_id', $article->id)->value('location'));

        StockLevel::query()->where('article_id', $article->id)->update(['location' => '']);
        ArticlePackaging::query()->where('article_id', $article->id)->update(['location' => '']);
        $this->deleteJson("/api/stock/locations/{$id}")->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_a_packaging_location_is_saved_with_the_packagings(): void
    {
        $this->actingAs(User::factory()->withRole('beheerder')->create());
        $article = $this->article('GRA-1');

        $this->putJson("/api/articles/{$article->id}/packagings", ['packagings' => [
            ['code' => 'DOOS', 'name' => 'Doos', 'factor' => 5, 'audience' => 'iedereen', 'location' => ' 20C-1 '],
        ]])->assertOk()->assertJsonPath('packagings.0.location', '20C-1');
    }

    public function test_a_location_of_another_organisation_is_404(): void
    {
        $this->actingAs(User::factory()->withRole('beheerder')->create());
        $id = $this->postJson('/api/stock/locations', ['code' => '40C-1'])->assertCreated()->json('data.0.id');
        $this->assertIsString($id);
        DB::table('stock_locations')->where('id', $id)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);

        $this->putJson("/api/stock/locations/{$id}", ['code' => '40C-2'])->assertNotFound();
        $this->deleteJson("/api/stock/locations/{$id}")->assertNotFound();
        $this->getJson('/api/stock/locations')->assertJsonCount(0, 'data');
        $this->assertSame(1, DB::table('stock_locations')->where('id', $id)->count());
    }
}
