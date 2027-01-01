<?php

namespace App\Domains\Webshop\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\SeriesVariants\SeriesVariant;
use App\Domains\Webshop\Promo;
use App\Domains\Webshop\ShopPricer;
use App\Domains\Webshop\WebshopText;
use App\Domains\Webshop\WholesaleTerms;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The webshop terms of an article. promo.value is signed: basis points for `pct` (-1500 = 15% lower), cents excluding
 * VAT for `amount`. The minimum order is rounded up to the pack size and may then be at most the highest quantity.
 */
final class UpdateArticleTermsRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'published' => ['required', 'boolean'],
            'brand' => ['sometimes', 'nullable', 'string', 'max:60'],
            'seo_title' => ['sometimes', 'nullable', 'string', 'max:70'],
            'seo_description' => ['sometimes', 'nullable', 'string', 'max:160'],
            'keywords' => ['sometimes', 'nullable', 'string', 'max:500'],
            'promo' => ['present', 'nullable', 'array:kind,value,from,until'],
            'promo.kind' => ['required_with:promo', 'string', Rule::in(Promo::KINDS)],
            'promo.value' => ['required_with:promo', 'integer', 'not_in:0', 'min:-'.Promo::MAX_AMOUNT_CENTS, 'max:'.Promo::MAX_RAISE_BP],
            'promo.from' => ['nullable', 'date_format:Y-m-d'],
            'promo.until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:promo.from'],
            'pack_size' => ['required', 'integer', 'min:1', 'max:'.WholesaleTerms::MAX_TERM],
            'min_qty' => ['required', 'integer', 'min:1', 'max:'.WholesaleTerms::MAX_TERM],
            'price_tiers' => ['present', 'array', 'max:'.WholesaleTerms::MAX_TIERS],
            'price_tiers.*' => ['array:min_qty,discount_bp'],
            'price_tiers.*.min_qty' => ['required', 'integer', 'min:2', 'max:'.ShopPricer::MAX_QTY, 'distinct'],
            'price_tiers.*.discount_bp' => ['required', 'integer', 'min:1', 'max:'.WholesaleTerms::MAX_TIER_BP],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'published' => 'in de webshop', 'brand' => 'merk', 'seo_title' => 'titel voor zoekmachines', 'seo_description' => 'omschrijving voor zoekmachines', 'keywords' => 'zoekwoorden', 'promo.kind' => 'soort aanpassing', 'promo.value' => 'aanpassing', 'promo.from' => 'startdatum',
            'promo.until' => 'einddatum', 'pack_size' => 'verpakkingseenheid', 'min_qty' => 'minimale afname', 'price_tiers' => 'staffels',
            'price_tiers.*.min_qty' => 'aantal', 'price_tiers.*.discount_bp' => 'korting',
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $article = $this->route('article');
            $id = $article instanceof Article ? $article->id : (is_string($article) ? $article : '');
            if ($this->boolean('published') && SeriesVariant::withTemporaryCode(array_filter([$id => Article::query()->whereKey($id)->first(['id', 'code'])?->code], is_string(...))) !== []) {
                $validator->errors()->add('published', WebshopText::get('temporary_code'));
            }
            $promo = $this->promo();
            if ($promo !== null) {
                $range = $promo['kind'] === Promo::KIND_PCT ? [-Promo::MAX_LOWER_BP, Promo::MAX_RAISE_BP] : [-Promo::MAX_AMOUNT_CENTS, Promo::MAX_AMOUNT_CENTS];
                if ($promo['value'] < $range[0] || $promo['value'] > $range[1]) {
                    $validator->errors()->add('promo.value', WebshopText::get('promo_out_of_range'));
                }
            }
            if ((new WholesaleTerms($this->integer('pack_size'), $this->integer('min_qty'), []))->minimum() > ShopPricer::MAX_QTY) {
                $validator->errors()->add('min_qty', WebshopText::get('minimum_too_high', ['max' => ShopPricer::MAX_QTY]));
            }
        }];
    }

    /**
     * @return array{kind: string, value: int, from: string|null, until: string|null}|null
     */
    public function promo(): ?array
    {
        $promo = $this->input('promo');
        if (! is_array($promo) || ! is_string($promo['kind'] ?? null) || ! is_numeric($promo['value'] ?? null)) {
            return null;
        }

        return [
            'kind' => $promo['kind'],
            'value' => (int) $promo['value'],
            'from' => is_string($promo['from'] ?? null) ? $promo['from'] : null,
            'until' => is_string($promo['until'] ?? null) ? $promo['until'] : null,
        ];
    }

    /**
     * @return list<array{min_qty: int, discount_bp: int}>
     */
    public function tiers(): array
    {
        $tiers = [];
        foreach ((array) $this->input('price_tiers', []) as $tier) {
            if (is_array($tier) && is_numeric($tier['min_qty'] ?? null) && is_numeric($tier['discount_bp'] ?? null)) {
                $tiers[] = ['min_qty' => (int) $tier['min_qty'], 'discount_bp' => (int) $tier['discount_bp']];
            }
        }

        return WholesaleTerms::tiersFrom($tiers);
    }
}
