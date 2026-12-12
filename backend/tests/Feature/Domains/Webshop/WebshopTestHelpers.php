<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticlePackaging;
use App\Domains\Articles\Category;
use App\Domains\Klanten\Customer;
use App\Domains\Webshop\CategoryDiscount;
use App\Domains\Webshop\ShopArticleTerms;
use App\Domains\Webshop\ShopClient;
use Illuminate\Support\Str;

/**
 * Builders for the webshop tests: a shop client, categories, published articles and customers, without the API.
 */
trait WebshopTestHelpers
{
    /** A shop client; returns its token. */
    private function shopToken(): string
    {
        $token = ShopClient::PREFIX.Str::random(48);
        $client = new ShopClient;
        $client->forceFill(['name' => 'Webshop', 'token_hash' => ShopClient::hash($token), 'token_hint' => substr($token, -4)])->save();

        return $token;
    }

    /**
     * @return array{Authorization: string}
     */
    private function shopHeaders(): array
    {
        return ['Authorization' => 'Bearer '.$this->shopToken()];
    }

    private function category(string $name, ?Category $parent = null): Category
    {
        $category = new Category;
        $category->forceFill(['name' => $name, 'level' => $parent === null ? 1 : $parent->level + 1, 'parent_id' => $parent?->id])->save();

        return $category;
    }

    private function categoryDiscount(Category $category, int $discountBp): void
    {
        $discount = new CategoryDiscount;
        $discount->forceFill(['category_id' => $category->id, 'discount_bp' => $discountBp])->save();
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
     * @param  array<string, mixed>  $fields
     */
    private function customer(string $group = 'particulier', array $fields = []): Customer
    {
        $customer = new Customer;
        $customer->forceFill(['name' => 'Klant', 'customer_group' => $group, ...$fields])->save();

        return $customer;
    }
}
