<?php

namespace Tests\Feature\Domains\Articles;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticlePackaging;
use App\Domains\Articles\ShippingSpecs;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Shipping data per article (Melding: TAK-0035): a shape per unit with the measures that fit it, the base weight on
 * the article, the fallbacks for sub-articles and packagings, and the rights and checks of the route.
 */
final class ArticleShippingTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $fields
     */
    private function article(string $code, array $fields = []): Article
    {
        $article = new Article;
        $article->forceFill(['code' => $code, 'name' => 'Artikel '.$code, 'unit' => 'rol', 'vat_rate' => 21, ...$fields])->save();

        return $article->refresh();
    }

    private function packaging(Article $article, string $code, int $factor): void
    {
        $packaging = new ArticlePackaging;
        $packaging->forceFill(['article_id' => $article->id, 'code' => $code, 'name' => 'Doos 4 rollen', 'factor' => $factor, 'audience' => 'iedereen'])->save();
    }

    public function test_the_route_needs_the_right_voorraad_and_checks_the_input(): void
    {
        $article = $this->article('IR-1620');
        $this->packaging($article, 'DOOS4', 4);
        $url = '/api/articles/'.$article->id.'/shipping';
        $roll = ['packaging_code' => null, 'shape' => 'rol', 'outer_diameter_mm' => 500, 'inner_diameter_mm' => 200, 'height_mm' => 200, 'weight_grams' => 8000];

        $this->getJson($url)->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->putJson($url, ['units' => [$roll]])->assertForbidden();
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->putJson('/api/articles/00000000-0000-4000-8000-000000000000/shipping', ['units' => [$roll]])->assertNotFound();
        $this->putJson($url, ['units' => [[...$roll, 'shape' => 'kist']]])->assertUnprocessable()->assertJsonValidationErrors('units.0.shape');
        $this->putJson($url, ['units' => [[...$roll, 'height_mm' => 0]]])->assertUnprocessable()->assertJsonValidationErrors('units.0.height_mm');
        $this->putJson($url, ['units' => [[...$roll, 'inner_diameter_mm' => 600]]])->assertUnprocessable()->assertJsonValidationErrors('units.0.inner_diameter_mm');
        $this->putJson($url, ['units' => [[...$roll, 'packaging_code' => 'PALLET']]])->assertUnprocessable()->assertJsonValidationErrors('units.0.packaging_code');

        $this->putJson($url, ['units' => [
            $roll,
            ['packaging_code' => 'doos4', 'shape' => 'doos', 'length_mm' => 520, 'width_mm' => 520, 'height_mm' => 820, 'weight_grams' => 33000, 'outer_diameter_mm' => 99],
        ]])->assertOk()
            ->assertJsonPath('data.units.0.own.shape', 'rol')
            ->assertJsonPath('data.units.0.own.weight_grams', 8000)
            ->assertJsonPath('data.units.1.packaging_code', 'DOOS4')
            ->assertJsonPath('data.units.1.own.outer_diameter_mm', null)
            ->assertJsonPath('data.units.1.applies.weight_grams', 33000);

        $article->refresh();
        $this->assertSame(8000, $article->weight_grams);
        $this->assertNull($article->shipping_specs[0]['weight_grams']);
        $this->assertSame(1, DB::table('audit_log')->where('event', 'articles.shipping_updated')->count());
    }

    public function test_a_sub_article_and_a_packaging_fall_back(): void
    {
        $group = $this->article('SL-16', ['is_group' => true, 'shipping_specs' => [['packaging_code' => null, 'shape' => 'rol', 'outer_diameter_mm' => 500, 'inner_diameter_mm' => 200, 'height_mm' => 200]], 'weight_grams' => 8000]);
        $sub = $this->article('SL-16-100', ['group_id' => $group->id]);
        $this->packaging($sub, 'DOOS4', 4);

        $base = ShippingSpecs::resolve($sub->refresh());
        $this->assertNotNull($base);
        $this->assertSame('artikelgroep', $base['source']);
        $this->assertSame(8000, $base['weight_grams']);
        $this->assertSame([500, 500, 200], ShippingSpecs::box($base));

        $box = ShippingSpecs::resolve($sub, 'doos4');
        $this->assertNotNull($box);
        $this->assertSame('berekend', $box['source']);
        $this->assertSame(32000, $box['weight_grams']);
        $this->assertNull(ShippingSpecs::box($box));

        $this->assertNull(ShippingSpecs::resolve($this->article('LOS-1')));
    }

    public function test_an_article_of_another_organisation_is_not_found(): void
    {
        $other = Tenant::query()->create(['name' => 'Ander bedrijf']);
        $article = $this->article('X-1');
        DB::table('articles')->where('id', $article->id)->update(['tenant_id' => $other->id]);

        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->getJson('/api/articles/'.$article->id.'/shipping')->assertNotFound();
    }
}
