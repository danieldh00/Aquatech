<?php

namespace Tests\Feature\Domains\Articles;

use App\Domains\Articles\Brand;
use App\Domains\Articles\Category;
use App\Domains\Articles\Kind;
use App\Domains\Suppliers\Supplier;
use App\Support\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Small builders for the article tests: categories, brands, kinds and suppliers without going through the API.
 */
trait ArticleTestHelpers
{
    /** The category of articles made by `articleInput`: an article now needs one (TAK-0090). */
    private function defaultCategoryId(): string
    {
        // Found again by name, so a test with a second organisation gets one in each.
        $existing = Category::query()->where('name', 'Standaard tweede categorie')->value('id');

        return is_string($existing) ? $existing : $this->category('Standaard hoofdcategorie', 'Standaard tweede categorie')->id;
    }

    /** A main category with one second-level category; returns the second level. */
    private function category(string $main = 'Beregening', string $second = 'Sproeiers', ?string $factor = null): Category
    {
        $root = new Category;
        $root->forceFill(['name' => $main, 'level' => 1])->save();
        $child = new Category;
        $child->forceFill(['name' => $second, 'level' => 2, 'parent_id' => $root->id, 'price_factor' => $factor])->save();

        return $child;
    }

    private function kind(string $kindCode = 'KBI', ?string $brandCode = 'UD'): Kind
    {
        $brand = null;
        if ($brandCode !== null) {
            $brand = Brand::query()->create(['code' => $brandCode, 'name' => 'Merk '.$brandCode]);
        }
        $kind = new Kind;
        $kind->forceFill(['code' => $kindCode, 'name' => 'Koppeling binnendraad', 'main_group_id' => $brand?->id])->save();

        return $kind;
    }

    private function supplier(string $name = 'Bosta', ?string $factor = null): Supplier
    {
        $supplier = Supplier::query()->create(['name' => $name]);
        $supplier->forceFill(['price_factor' => $factor])->save();

        return $supplier;
    }

    /** Articles whose ids do not follow the order of their codes, as after years of adding articles. */
    private function manyArticles(int $count): void
    {
        $rows = [];
        for ($number = 1; $number <= $count; $number++) {
            $rows[] = ['id' => (string) Str::uuid(), 'tenant_id' => app(Tenancy::class)->id(), 'code' => sprintf('M.%04d', $number), 'name' => 'Artikel', 'unit' => 'st'];
        }
        DB::table('articles')->insert($rows);
    }

    /**
     * The id in a JSON answer.
     *
     * @param  TestResponse<Response>  $response
     */
    private function idOf(TestResponse $response): string
    {
        $id = $response->json('id');
        $this->assertIsString($id);

        return $id;
    }

    /**
     * Minimal valid input for a new article.
     *
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function articleInput(array $extra = []): array
    {
        return [
            'code' => 'SPR-100',
            'name' => 'Sproeier 100',
            'unit' => 'st',
            'vat_rate' => 21,
            'price_mode' => 'vast',
            'cost_price_cents' => 1000,
            'sale_price_cents' => 1995,
            'category_id' => $this->defaultCategoryId(),
            ...$extra,
        ];
    }
}
