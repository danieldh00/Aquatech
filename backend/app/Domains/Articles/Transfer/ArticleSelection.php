<?php

namespace App\Domains\Articles\Transfer;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleAlias;
use App\Domains\Articles\ArticleSupplier;
use App\Domains\Articles\Brand;
use App\Domains\Articles\Ean;
use App\Domains\Articles\Http\ArticleListFilter;
use App\Domains\Suppliers\SupplierDirectory;
use App\Domains\Webshop\ShopArticleTerms;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Which articles go into the Excel file (Melding: TAK-0674): all of them, or those of a brand, a category (with everything below
 * it) or a search term. The term also looks at the brand and the suppliers, because a name such as that of a product line is
 * often only there. A group and its sub-articles keep together: a hit on the group brings its sub-articles, a hit on a
 * sub-article its group. A selection leaves archived articles out.
 */
final readonly class ArticleSelection
{
    public function __construct(public string $search = '', public string $brand = '', public string $categoryId = '') {}

    /**
     * @return Builder<Article>
     */
    public function query(): Builder
    {
        $query = Article::query();
        if ($this->search === '' && $this->brand === '' && $this->categoryId === '') {
            return $query;
        }
        $query->whereNull('archived_at');
        if ($this->categoryId !== '') {
            $query->ownOrOfGroup('category_id', ArticleListFilter::withDescendants($this->categoryId));
        }
        if ($this->brand !== '') {
            $this->family($query, $this->ofBrand(Str::lower($this->brand), false));
        }
        if ($this->search !== '') {
            $this->family($query, $this->matching());
        }

        return $query;
    }

    /**
     * @param  Builder<Article>  $query
     * @param  Closure(Builder<Article>): mixed  $matches
     */
    private function family(Builder $query, Closure $matches): void
    {
        $query->where(fn (Builder $any) => $any->where($matches)
            ->orWhereIn('group_id', Article::query()->select('id')->where('is_group', true)->where($matches))
            ->orWhereIn('id', Article::query()->select('group_id')->whereNotNull('group_id')->whereNull('archived_at')->where($matches)));
    }

    /**
     * @return Closure(Builder<Article>): mixed
     */
    private function matching(): Closure
    {
        $pattern = '%'.addcslashes($this->search, '%_\\').'%';
        $suppliers = [];
        foreach (app(SupplierDirectory::class)->choices() as $supplier) {
            if (str_contains(Str::lower($supplier['name']), Str::lower($this->search))) {
                $suppliers[] = $supplier['id'];
            }
        }

        return fn (Builder $match) => $match->whereLike('code', $pattern)->orWhereLike('name', $pattern)->orWhereLike('manufacturer_code', $pattern)
            ->orWhereIn('ean', Ean::forms($this->search))
            ->orWhereIn('id', ArticleAlias::query()->select('article_id')->whereLike('alias', $pattern))
            ->orWhereIn('id', ArticleSupplier::query()->select('article_id')->where(fn (Builder $link) => $link->whereLike('supplier_sku', $pattern)->orWhereIn('supplier_id', $suppliers)))
            ->orWhere($this->ofBrand($pattern, true));
    }

    /**
     * The brand of the article screen, or the one inside the article code.
     *
     * @return Closure(Builder<Article>): mixed
     */
    private function ofBrand(string $brand, bool $like): Closure
    {
        return static fn (Builder $match) => $match
            ->whereIn('id', ShopArticleTerms::query()->select('article_id')->when($like, fn (Builder $terms) => $terms->whereLike('brand', $brand), fn (Builder $terms) => $terms->whereRaw('lower(brand) = ?', [$brand])))
            ->orWhereIn('main_group_id', Brand::query()->select('id')->when($like, fn (Builder $brands) => $brands->whereLike('name', $brand), fn (Builder $brands) => $brands->whereRaw('lower(name) = ?', [$brand])));
    }
}
