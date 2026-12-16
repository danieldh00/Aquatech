<?php

namespace Tests\Feature\Domains\Articles;

use App\Domains\Articles\Article;
use App\Domains\Articles\SizeFormat;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
        $sub = $this->idOf($this->postJson("/api/articles/{$group}/sub-items", ['values' => ['Maat' => '16 mm 1/2'], 'code' => 'TYL-16']));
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
}
