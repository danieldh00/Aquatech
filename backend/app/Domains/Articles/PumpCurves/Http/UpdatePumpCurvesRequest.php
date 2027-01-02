<?php

namespace App\Domains\Articles\PumpCurves\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleText;
use App\Domains\Articles\PumpCurves\PumpCurves;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Changed curves: `curves[articleId]` = all points of that article (m³ per hour and metres); an empty list removes them.
 *
 * @phpstan-import-type Point from PumpCurves
 */
final class UpdatePumpCurvesRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $number = ['required', 'numeric', 'min:0', 'max:'.PumpCurves::MAX_VALUE];

        return [
            'curves' => ['required', 'array', 'max:200'],
            'curves.*' => ['array', 'list', 'max:'.PumpCurves::MAX_POINTS],
            'curves.*.*' => ['array:flow,head'],
            'curves.*.*.flow' => $number,
            'curves.*.*.head' => $number,
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(PumpCurves $curves): array
    {
        return [
            function (Validator $validator) use ($curves): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }
                /** @var Article $article */
                $article = $this->route('article');
                $known = $curves->isOn($article) ? array_column($curves->rows($article), 'id') : [];
                foreach ($this->curves() as $articleId => $points) {
                    $flows = array_map(static fn (array $point): string => (string) $point['flow'], $points);
                    if (! in_array($articleId, $known, true)) {
                        $validator->errors()->add("curves.$articleId", ArticleText::get('pump_curve_unknown'));
                    } elseif (count($points) === 1) {
                        $validator->errors()->add("curves.$articleId", ArticleText::get('pump_curve_too_short'));
                    } elseif (count(array_unique($flows)) < count($flows)) {
                        $validator->errors()->add("curves.$articleId", ArticleText::get('pump_curve_same_flow'));
                    }
                }
            },
        ];
    }

    /**
     * @return array<string, list<Point>>
     */
    public function curves(): array
    {
        $number = static fn (mixed $value): float => is_numeric($value) ? round((float) $value, 3) : 0.0;
        $result = [];
        foreach ($this->array('curves') as $articleId => $points) {
            $result[(string) $articleId] = array_values(array_map(static fn (mixed $point): array => [
                'flow' => $number(is_array($point) ? $point['flow'] ?? null : null), 'head' => $number(is_array($point) ? $point['head'] ?? null : null),
            ], is_array($points) ? $points : []));
        }

        return $result;
    }
}
