<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticlePackaging;
use App\Domains\Articles\Category;
use App\Domains\Klanten\Customer;
use App\Domains\PriceAgreements\PriceGroup;
use App\Domains\PriceAgreements\PriceGroupRule;
use App\Domains\Webshop\Accounts\ShopSessions;
use App\Domains\Webshop\ShopArticleTerms;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * Builders for the webshop tests: a shop client, categories, published articles and customers, without the API.
 */
trait WebshopTestHelpers
{
    /**
     * Registers the test-only copy of the removed token API /api/shop/* (Melding: TAK-0304) before every test that uses this
     * trait (Laravel calls it as the trait's setUp). Production has no such routes.
     */
    protected function setUpWebshopTestHelpers(): void
    {
        Route::middleware('api')->prefix('api')->group(base_path('tests/Support/shop-api-routes.php'));
        Route::getRoutes()->refreshNameLookups();
        Route::getRoutes()->refreshActionLookups();
    }

    /**
     * The request headers of a call to /api/shop/...: none, there is no client token any more.
     *
     * @return array<string, string>
     */
    private function shopHeaders(): array
    {
        return [];
    }

    /**
     * Starts the per-visitor limits of the shop routes (ThrottleShopVisitors) over, as a visitor that waited a minute. Before
     * Melding: TAK-0304 every shopHeaders() call made a new client with its own limits, and some tests relied on that.
     */
    private function freshShopLimits(): void
    {
        Cache::flush();
    }

    private function category(string $name, ?Category $parent = null): Category
    {
        $category = new Category;
        $category->forceFill(['name' => $name, 'level' => $parent === null ? 1 : $parent->level + 1, 'parent_id' => $parent?->id])->save();

        return $category;
    }

    /** A row the removed screen Zakelijke kortingen left behind: kept in the database, read by nothing (Melding: TAK-0469). */
    private function categoryDiscount(Category $category, int $discountBp): void
    {
        DB::table('shop_category_discounts')->insert([
            'id' => Str::uuid7()->toString(), 'tenant_id' => $category->tenant_id, 'category_id' => $category->id,
            'discount_bp' => $discountBp, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * A price group of Prijsafspraken (ADR 0150) with signed adjustments in basis points per category; returns its id.
     *
     * @param  array<string, int>  $rules  adjustment by category id (-1000 = 10% discount)
     */
    private function priceGroup(string $name, array $rules): string
    {
        $group = new PriceGroup;
        $group->forceFill(['name' => $name, 'sort' => 99])->save();
        foreach ($rules as $categoryId => $adjustmentBp) {
            $rule = new PriceGroupRule;
            $rule->forceFill(['price_group_id' => $group->id, 'category_id' => $categoryId, 'adjustment_bp' => $adjustmentBp])->save();
        }

        return $group->id;
    }

    /**
     * An article; published in the shop unless `published` is false. Terms go in `terms`.
     *
     * @param  array<string, mixed>  $fields
     * @param  array<string, mixed>  $terms
     */
    private function shopArticle(string $code, int $saleCents, array $fields = [], array $terms = [], bool $published = true): Article
    {
        $article = new Article;
        $article->forceFill([
            'code' => $code, 'name' => 'Artikel '.$code, 'unit' => 'st', 'vat_rate' => 21, 'sale_price_cents' => $saleCents, ...$fields,
        ])->save();
        $row = new ShopArticleTerms;
        $row->forceFill(['article_id' => $article->id, 'published' => $published, ...$terms])->save();

        return $article;
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    private function packaging(Article $article, string $code, int $factor, array $fields = []): void
    {
        $packaging = new ArticlePackaging;
        $packaging->forceFill(['article_id' => $article->id, 'code' => $code, 'name' => 'Doos', 'factor' => $factor, 'audience' => 'iedereen', ...$fields])->save();
    }

    /**
     * A customer who may order on account (off by default in the app, Melding: TAK-0371); the tests about that switch it off.
     *
     * @param  array<string, mixed>  $fields
     */
    private function customer(string $group = 'particulier', array $fields = []): Customer
    {
        $customer = new Customer;
        $customer->forceFill(['name' => 'Klant', 'customer_group' => $group, 'on_account_allowed' => true, ...$fields])->save();

        return $customer;
    }

    /**
     * The shop API headers with a session of this customer's account (made when the customer has none): only with it
     * may POST /api/shop/prices price for the customer (Melding: TAK-0183).
     *
     * @return array<string, string>
     */
    private function customerSession(Customer $customer): array
    {
        if ($customer->user_id === null) {
            $user = User::factory()->create(['email' => 'klant-'.Str::random(8).'@example.test']);
            $customer->forceFill(['user_id' => $user->id])->save();
        }
        $user = User::query()->findOrFail($customer->user_id);

        return [ShopSessions::HEADER => app(ShopSessions::class)->start($user)];
    }
}
