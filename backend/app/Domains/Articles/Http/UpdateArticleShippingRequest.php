<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticlePackaging;
use App\Domains\Articles\ShippingSpecs;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * The shipping data of an article (Melding: TAK-0035); the list replaces the old one. An entry is the base unit
 * (no packaging code) or a packaging of the article. Measures in whole millimetres, weights in grams.
 */
final class UpdateArticleShippingRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return ShippingSpecs::validation('units');
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }
                $known = $this->article()->packagings->map(fn (ArticlePackaging $packaging): string => strtoupper($packaging->code))->all();
                foreach ($this->array('units') as $index => $row) {
                    $code = is_array($row) && is_string($row['packaging_code'] ?? null) ? strtoupper(trim($row['packaging_code'])) : '';
                    if ($code !== '' && ! in_array($code, $known, true)) {
                        $validator->errors()->add('units.'.$index.'.packaging_code', 'Deze verpakking hoort niet bij het artikel.');
                    }
                    if (is_array($row) && ($row['shape'] ?? null) === ShippingSpecs::ROLL && is_int($row['inner_diameter_mm'] ?? null) && is_int($row['outer_diameter_mm'] ?? null)
                        && $row['inner_diameter_mm'] >= $row['outer_diameter_mm']) {
                        $validator->errors()->add('units.'.$index.'.inner_diameter_mm', 'De binnendiameter moet kleiner zijn dan de buitendiameter.');
                    }
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['units.*.shape' => 'vorm', 'units.*.length_mm' => 'lengte', 'units.*.width_mm' => 'breedte', 'units.*.height_mm' => 'hoogte',
            'units.*.outer_diameter_mm' => 'buitendiameter', 'units.*.inner_diameter_mm' => 'binnendiameter', 'units.*.weight_grams' => 'gewicht'];
    }

    /**
     * The clean list, the base unit's weight taken out (that is stored on the article).
     *
     * @return array{specs: list<array<string, mixed>>, base_weight: int|null, has_base: bool}
     */
    public function specs(): array
    {
        $specs = ShippingSpecs::clean($this->input('units'));
        $baseWeight = null;
        $hasBase = false;
        foreach ($specs as $index => $spec) {
            if ($spec['packaging_code'] === null) {
                $hasBase = true;
                $baseWeight = $spec['weight_grams'];
                $specs[$index]['weight_grams'] = null;
            }
        }

        return ['specs' => $specs, 'base_weight' => $baseWeight, 'has_base' => $hasBase];
    }

    public function article(): Article
    {
        $article = $this->route('article');
        assert($article instanceof Article);

        return $article;
    }
}
