<?php

namespace Tests\Feature\Domains\Articles;

use App\Domains\Articles\Article;
use App\Domains\Articles\SizeFormat;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Sizes made of a diameter and a thread size are written "<diameter> x <thread>" (TAK-0141): the notation itself and
 * the one-time conversion of stored names and option values with preview and confirmation.
 */
final class SizeConversionTest extends TestCase
{
    use ArticleTestHelpers, RefreshDatabase;

    public function test_a_diameter_and_a_thread_size_get_an_x(): void
    {
        $this->assertSame('16 x 1/2', SizeFormat::normalize('16 mm 1/2'));
        $this->assertSame('20 x 3/4', SizeFormat::normalize('20 mm 3/4'));
        $this->assertSame('25 x 1', SizeFormat::normalize('25 mm 1"'));
        $this->assertSame('32 x 1 1/4', SizeFormat::normalize('32 mm * 1 1/4 "'));
        $this->assertSame('PE t stuk binnendraad 16 x 1/2 tyleen koppeling', SizeFormat::normalize('PE t stuk binnendraad 16 mm * 1/2 " tyleen koppeling'));
        $this->assertSame('16 x 1/2', SizeFormat::normalize('16 x 1/2'));
    }

    public function test_other_sizes_stay_as_they_are(): void
    {
        $this->assertSame('63 × 32 × 63 mm', SizeFormat::normalize('63 × 32 × 63 mm'));
        $this->assertSame('4 x 1,5 – 10 meter', SizeFormat::normalize('4 x 1,5 – 10 meter'));
        $this->assertSame('Buis 20 mm', SizeFormat::normalize('Buis 20 mm'));
        $this->assertSame('10 1/2 cm', SizeFormat::normalize('10 1/2 cm'));
        $this->assertSame('Motor 1 1/2 pk', SizeFormat::normalize('Motor 1 1/2 pk'));
        $this->assertSame('Pijp 3 1/2 inch', SizeFormat::normalize('Pijp 3 1/2 inch'));
        $this->assertSame('Kraan 1 1/4 BSP', SizeFormat::normalize('Kraan 1 1/4 BSP'));
        $this->assertSame('Pijp 1 1/2"', SizeFormat::normalize('Pijp 1 1/2"'));
        $this->assertSame('Nippel 1 1/2" BSP', SizeFormat::normalize('Nippel 1 1/2" BSP'));
    }

    public function test_routes_need_sign_in_and_the_right(): void
    {
        $this->getJson('/api/articles/size-conversion')->assertUnauthorized();
        $this->postJson('/api/articles/size-conversion', [])->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->getJson('/api/articles/size-conversion')->assertForbidden();
        $this->postJson('/api/articles/size-conversion', ['ids' => []])->assertForbidden();
    }

    public function test_preview_lists_old_and_new_and_apply_changes_only_the_confirmed_articles(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $group = $this->idOf($this->postJson('/api/articles', [
            ...$this->articleInput(['code' => 'TYL', 'name' => 'PE t stuk binnendraad 16 mm * 1/2 " tyleen koppeling']),
            'is_group' => true, 'options' => [['name' => 'Maat', 'values' => ['16 mm 1/2', '20 mm 3/4']]],
        ]));
        $this->postJson("/api/articles/{$group}/sub-items", ['values' => ['Maat' => '16 mm 1/2'], 'code' => 'TYL-16'])->assertSuccessful();
        $sub = (string) Article::query()->where('code', 'TYL-16')->value('id');
        $other = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'ZZ-1', 'name' => 'Buis 63 × 32 × 63 mm'])));
        $unconfirmed = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'ZZ-2', 'name' => 'Nippel 20 mm 3/4'])));

        $preview = $this->getJson('/api/articles/size-conversion')->assertOk()->assertJsonPath('total', 3)->json('items');
        $this->assertIsArray($preview);
        $this->assertSame(['TYL', 'TYL-16', 'ZZ-2'], array_column($preview, 'code'));

        $this->postJson('/api/articles/size-conversion', ['ids' => [$group, $sub]])->assertOk()->assertJsonPath('converted', 2)->assertJsonPath('skipped', []);

        $this->assertSame('PE t stuk binnendraad 16 x 1/2 tyleen koppeling', Article::query()->findOrFail($group)->name);
        $this->assertSame([['name' => 'Maat', 'values' => ['16 x 1/2', '20 x 3/4']]], Article::query()->findOrFail($group)->options);
        $this->assertSame(['Maat' => '16 x 1/2'], Article::query()->findOrFail($sub)->sub_values);
        $this->assertSame('Nippel 20 mm 3/4', Article::query()->findOrFail($unconfirmed)->name);
        $this->assertSame('Buis 63 × 32 × 63 mm', Article::query()->findOrFail($other)->name);
        $this->getJson('/api/articles/size-conversion')->assertOk()->assertJsonPath('total', 1);
    }

    public function test_an_article_of_another_organisation_is_not_listed_and_stays_unchanged(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $foreign = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'EXT-1', 'name' => 'Nippel 20 mm 3/4'])));
        DB::table((new Article)->getTable())->where('id', $foreign)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);

        $this->getJson('/api/articles/size-conversion')->assertOk()->assertJsonPath('total', 0);
        $this->postJson('/api/articles/size-conversion', ['ids' => [$foreign]])->assertOk()->assertJsonPath('converted', 0);
        $this->assertSame('Nippel 20 mm 3/4', DB::table((new Article)->getTable())->where('id', $foreign)->value('name'));
    }

    public function test_converting_a_group_takes_its_sub_articles_along(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $group = $this->idOf($this->postJson('/api/articles', [
            ...$this->articleInput(['code' => 'GRP', 'name' => 'Groep']),
            'is_group' => true, 'options' => [['name' => 'Maat', 'values' => ['16 mm 1/2']]],
        ]));
        $this->postJson("/api/articles/{$group}/sub-items", ['values' => ['Maat' => '16 mm 1/2'], 'code' => 'GRP-16', 'name' => 'Eigen'])->assertSuccessful();
        $sub = (string) Article::query()->where('code', 'GRP-16')->value('id');

        $this->postJson('/api/articles/size-conversion', ['ids' => [$group]])->assertOk()->assertJsonPath('converted', 2);
        $this->assertSame(['Maat' => '16 x 1/2'], Article::query()->findOrFail($sub)->sub_values);
    }

    public function test_a_group_with_only_an_option_value_change_is_listed_and_converted(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $group = $this->idOf($this->postJson('/api/articles', [
            ...$this->articleInput(['code' => 'OPT', 'name' => 'Schone naam']),
            'is_group' => true, 'options' => [['name' => 'Maat', 'values' => ['16 mm 1/2']]],
        ]));

        $this->getJson('/api/articles/size-conversion')->assertOk()
            ->assertJsonPath('items.0.code', 'OPT')
            ->assertJsonPath('items.0.changes.0.field', 'Keuzelijst Maat')
            ->assertJsonPath('items.0.changes.0.new', '16 x 1/2');
        $this->postJson('/api/articles/size-conversion', ['ids' => [$group]])->assertOk()->assertJsonPath('converted', 1);
        $this->assertSame([['name' => 'Maat', 'values' => ['16 x 1/2']]], Article::query()->findOrFail($group)->options);
    }
}
