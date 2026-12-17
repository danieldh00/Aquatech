<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticlePackaging;
use App\Domains\Articles\Category;
use App\Domains\Webshop\ShippingClasses\ClassResolver;
use App\Domains\Webshop\ShippingClasses\ShippingClass;
use App\Domains\Webshop\ShippingClasses\ShippingClasses;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\WebshopOn;
use Tests\TestCase;

/**
 * Melding: TAK-0153. The automatic shipping class: limits per class (weight, girth, length), the first class from the
 * top that fits, a class chosen by hand always wins, missing data falls back to the category with a flag, and the
 * article screen shows the class per unit with the reason.
 */
final class AutoShippingClassTest extends TestCase
{
    use RefreshDatabase, WebshopOn;

    /** @var array<string, string> name => id */
    private array $classes = [];

    protected function setUp(): void
    {
        parent::setUp();
        // As the example of the melding: small parcel, DPD parcel, pallet, length transport, pickup without limits.
        $rows = [
            ['Doos klein', 10000, 1500, 600],
            ['Pakket medium', 31500, 3000, 1750],
            ['Europallet', 1000000, null, 1200],
            ['Lengtetransport', null, null, 6000],
            ['Alleen afhalen', null, null, null],
        ];
        foreach ($rows as $sort => [$name, $weight, $girth, $length]) {
            $class = new ShippingClass;
            $class->forceFill(['name' => $name, 'sort' => $sort, 'rate_cents' => 500, 'pickup_only' => $name === 'Alleen afhalen', 'island_rule' => 'normaal',
                'max_weight_grams' => $weight, 'max_girth_mm' => $girth, 'max_length_mm' => $length])->save();
            $this->classes[$name] = $class->id;
        }
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    private function article(string $code, array $fields = []): Article
    {
        $article = new Article;
        $article->forceFill(['code' => $code, 'name' => 'Artikel '.$code, 'unit' => 'stuk', 'vat_rate' => 21, ...$fields])->save();

        return $article->refresh();
    }

    /**
     * The class id of one line.
     */
    private function classOf(Article $article, ?string $packaging = null): ?string
    {
        $lines = [['article_id' => $article->id, 'base_qty' => 1, 'packaging_code' => $packaging]];

        return app(ClassResolver::class)->forLines($lines, app(ShippingClasses::class)->rows())[0]['id'] ?? null;
    }

    public function test_the_first_class_that_fits_is_chosen_per_unit_and_packaging(): void
    {
        // Roll 50 x 20 cm, 8 kg: girth 50 + 100 + 40 = 190 cm, too big for Doos klein (150), fits Pakket medium.
        $roll = $this->article('IR-1620', ['weight_grams' => 8000, 'shipping_specs' => [
            ['packaging_code' => null, 'shape' => 'rol', 'outer_diameter_mm' => 500, 'inner_diameter_mm' => null, 'height_mm' => 200],
            ['packaging_code' => 'DOOS4', 'shape' => 'doos', 'length_mm' => 520, 'width_mm' => 520, 'height_mm' => 820, 'weight_grams' => 33000],
        ]]);
        $packaging = new ArticlePackaging;
        $packaging->forceFill(['article_id' => $roll->id, 'code' => 'DOOS4', 'name' => 'Doos 4 rollen', 'factor' => 4, 'audience' => 'iedereen'])->save();

        $this->assertSame($this->classes['Pakket medium'], $this->classOf($roll));
        // Box of 4: 33 kg, too heavy for 31,5 kg: the pallet.
        $this->assertSame($this->classes['Europallet'], $this->classOf($roll, 'DOOS4'));

        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/articles/'.$roll->id.'/shipping-class')->assertOk()
            ->assertJsonPath('data.auto', true)
            ->assertJsonPath('data.applies.source', 'automatisch')
            ->assertJsonPath('data.applies.reason', 'automatisch: gordelmaat te groot voor Doos klein (max 150 cm)')
            ->assertJsonPath('data.units.0.girth_mm', 1900)
            ->assertJsonPath('data.units.1.code', 'DOOS4')
            ->assertJsonPath('data.units.1.applies.reason', 'automatisch: te zwaar voor Pakket medium (max 31,5 kg)')
            ->assertJsonPath('data.packagings.0.shipping_class_id', 'auto');

        // A changed limit counts at once.
        DB::table('shipping_classes')->where('id', $this->classes['Doos klein'])->update(['max_girth_mm' => 2000]);
        $this->assertSame($this->classes['Doos klein'], $this->classOf($roll));
    }

    public function test_a_class_chosen_by_hand_wins_and_missing_data_falls_back_with_a_flag(): void
    {
        $category = new Category;
        $category->forceFill(['name' => 'Slangen', 'sort' => 0, 'level' => 1, 'shipping_class_id' => $this->classes['Lengtetransport']])->save();
        $article = $this->article('IR-500', ['category_id' => $category->id]);

        $this->actingAs(User::factory()->admin()->create());
        $url = '/api/articles/'.$article->id.'/shipping-class';
        $this->getJson($url)->assertOk()
            ->assertJsonPath('data.applies.class_id', $this->classes['Lengtetransport'])
            ->assertJsonPath('data.applies.reason', 'van categorie Slangen (maten of gewicht ontbreken)')
            ->assertJsonPath('data.applies.flagged', true);

        $this->putJson($url, ['shipping_class_id' => $this->classes['Doos klein'], 'switch_qty' => null, 'switch_class_id' => null, 'packagings' => []])->assertOk()
            ->assertJsonPath('data.auto', false)
            ->assertJsonPath('data.applies.reason', 'handmatig gekozen')
            ->assertJsonPath('data.applies.flagged', false);

        // "Volgt categorie": no automatic class, no flag.
        $this->putJson($url, ['shipping_class_id' => null, 'auto' => false, 'switch_qty' => null, 'switch_class_id' => null, 'packagings' => []])->assertOk()
            ->assertJsonPath('data.auto', false)
            ->assertJsonPath('data.applies.reason', 'van categorie Slangen')
            ->assertJsonPath('data.applies.flagged', false);
        $this->putJson($url, ['shipping_class_id' => null, 'auto' => 'ja', 'switch_qty' => null, 'switch_class_id' => null, 'packagings' => []])
            ->assertUnprocessable()->assertJsonValidationErrors('auto');
    }

    public function test_a_unit_that_fits_nowhere_gets_the_heaviest_limited_class_and_a_flag(): void
    {
        $beam = $this->article('BALK', ['weight_grams' => 2000000, 'shipping_specs' => [
            ['packaging_code' => null, 'shape' => 'stuk', 'length_mm' => 8000, 'width_mm' => 100, 'height_mm' => 100],
        ]]);

        $this->assertSame($this->classes['Lengtetransport'], $this->classOf($beam));
        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/articles/'.$beam->id.'/shipping-class')->assertOk()->assertJsonPath('data.applies.flagged', true);
    }

    public function test_the_screen_keeps_the_limits_and_checks_them(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/webshop/shipping-classes')->assertOk()->assertJsonPath('data.classes.1.max_weight_grams', 31500);
        $classes = array_map(static fn (array $class): array => [...$class, 'max_girth_mm' => 0], app(ShippingClasses::class)->rows());

        $this->putJson('/api/webshop/shipping-classes', ['classes' => $classes, 'islands' => []])->assertUnprocessable()->assertJsonValidationErrors('classes.0.max_girth_mm');
        $classes[0]['max_girth_mm'] = 1200;
        $classes[1]['max_girth_mm'] = 3000;
        $classes[2]['max_girth_mm'] = null;
        $classes[3]['max_girth_mm'] = null;
        $classes[4]['max_girth_mm'] = null;
        $this->putJson('/api/webshop/shipping-classes', ['classes' => $classes, 'islands' => []])->assertOk()->assertJsonPath('data.classes.0.max_girth_mm', 1200);
    }
}
