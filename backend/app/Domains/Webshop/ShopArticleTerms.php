<?php

namespace App\Domains\Webshop;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * The webshop terms of one article (ADR 0045): published, a temporary price change and the wholesale terms.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $article_id
 * @property bool $published
 * @property string|null $promo_kind
 * @property int|null $promo_value
 * @property CarbonImmutable|null $promo_from
 * @property CarbonImmutable|null $promo_until
 * @property int $pack_size
 * @property int $min_qty
 * @property list<array{min_qty: int, discount_bp: int}> $price_tiers
 * @property list<string>|null $legacy_category_names shop category names from the old app; display only (migration 0545)
 * @property string|null $brand brand for the product data of the shop page (migration 0548)
 * @property string|null $seo_title title in search results; empty = built from the name
 * @property string|null $seo_description description in search results; empty = the start of the description
 * @property string|null $keywords comma separated search keywords for the shop search; never shown in the shop, only to staff (article form, Excel export) (migration 0607)
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class ShopArticleTerms extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'shop_article_terms';

    /** The columns every reader needs; never SELECT *. */
    public const array COLUMNS = ['id', 'article_id', 'published', 'promo_kind', 'promo_value', 'promo_from', 'promo_until', 'pack_size', 'min_qty', 'price_tiers', 'legacy_category_names', 'brand', 'seo_title', 'seo_description', 'keywords'];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'published' => false,
        'promo_kind' => null,
        'promo_value' => null,
        'promo_from' => null,
        'promo_until' => null,
        'pack_size' => 1,
        'min_qty' => 1,
        'price_tiers' => '[]',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'published' => 'boolean',
            'promo_value' => 'integer',
            'promo_from' => 'immutable_date',
            'promo_until' => 'immutable_date',
            'pack_size' => 'integer',
            'min_qty' => 'integer',
            'price_tiers' => 'array',
            'legacy_category_names' => 'array',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** The promo as a value object, or null without one. */
    public function promo(): ?Promo
    {
        if ($this->promo_kind === null || $this->promo_value === null) {
            return null;
        }

        return new Promo($this->promo_kind, $this->promo_value, $this->promo_from?->toDateString(), $this->promo_until?->toDateString());
    }

    public function wholesale(): WholesaleTerms
    {
        return new WholesaleTerms($this->pack_size, $this->min_qty, WholesaleTerms::tiersFrom($this->price_tiers));
    }
}
