<?php

namespace App\Domains\Webshop\ShippingClasses\Http;

use App\Domains\Articles\Article;
use App\Domains\Webshop\ShippingClasses\ClassResolver;
use App\Domains\Webshop\ShippingClasses\ShippingClasses;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

/**
 * The shipping class of one article (Melding: TAK-0080, ADR 0152): its own class, or none with `auto` (TAK-0153: true =
 * automatic from weight and measures, the default; false = follows article group or category), an optional quantity
 * switch (both fields or neither) and a class per packaging code ('auto' = automatic, the default; null = follows the
 * article). Every class must be a class of this tenant and every code a packaging of this article.
 */
final class UpdateArticleShippingClassRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'shipping_class_id' => ['present', 'nullable', 'uuid'],
            'auto' => ['sometimes', 'boolean'],
            'switch_qty' => ['present', 'nullable', 'integer', 'min:2', 'max:1000000', 'required_with:switch_class_id'],
            'switch_class_id' => ['present', 'nullable', 'uuid', 'required_with:switch_qty'],
            'packagings' => ['present', 'array', 'max:30'],
            'packagings.*' => ['array:code,shipping_class_id'],
            'packagings.*.code' => ['required', 'string', 'max:40', 'distinct'],
            'packagings.*.shipping_class_id' => ['present', 'nullable', 'string', static function (string $attribute, mixed $value, Closure $fail): void {
                if (is_string($value) && $value !== ArticleShippingClassController::AUTO && ! Str::isUuid($value)) {
                    $fail('Kies een verzendklasse uit de lijst.');
                }
            }],
        ];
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
                $packagingIds = array_diff(array_values($this->packagingClasses()), [ClassResolver::PACKAGING_FOLLOWS]);
                $classIds = array_values(array_filter([$this->input('shipping_class_id'), $this->input('switch_class_id'), ...$packagingIds], is_string(...)));
                if (! app(ShippingClasses::class)->known($classIds)) {
                    $validator->errors()->add('shipping_class_id', 'Deze verzendklasse bestaat niet (meer). Vernieuw de pagina.');
                }
                $codes = [];
                foreach (DB::table('article_packagings')->where('tenant_id', $this->article()->tenant_id)->where('article_id', $this->article()->id)->pluck('code')->all() as $code) {
                    if (is_string($code)) {
                        $codes[] = $code;
                    }
                }
                // Every sent packaging must belong to the article, also one sent without a class.
                $sent = [];
                foreach ((array) $this->input('packagings', []) as $row) {
                    if (is_array($row) && is_string($row['code'] ?? null)) {
                        $sent[] = $row['code'];
                    }
                }
                if (array_diff($sent, $codes) !== []) {
                    $validator->errors()->add('packagings', 'Een verpakking bestaat niet (meer) bij dit artikel. Vernieuw de pagina.');
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['shipping_class_id' => 'verzendklasse', 'switch_qty' => 'vanaf aantal', 'switch_class_id' => 'verzendklasse vanaf dat aantal'];
    }

    /**
     * The packaging map to store, as code => class id or 'volgt' (follows the article); an automatic packaging is left
     * out (that is the default).
     *
     * @return array<string, string>
     */
    public function packagingClasses(): array
    {
        $map = [];
        foreach ((array) $this->input('packagings', []) as $row) {
            if (! is_array($row) || ! is_string($row['code'] ?? null) || ($row['shipping_class_id'] ?? null) === ArticleShippingClassController::AUTO) {
                continue;
            }
            $map[$row['code']] = is_string($row['shipping_class_id'] ?? null) ? $row['shipping_class_id'] : ClassResolver::PACKAGING_FOLLOWS;
        }

        return $map;
    }

    /**
     * The fields to store on the article.
     *
     * @return array{shipping_class_id: string|null, shipping_class_auto: bool, shipping_switch_qty: int|null, shipping_switch_class_id: string|null, shipping_packaging_classes: string}
     */
    public function fields(): array
    {
        // The integer rule also lets "20" through; read it as a number.
        $qty = filter_var($this->safe()->offsetGet('switch_qty'), FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE);
        $switchClass = $this->safe()->offsetGet('switch_class_id');
        $own = $this->safe()->offsetGet('shipping_class_id');

        return [
            'shipping_class_id' => is_string($own) ? $own : null,
            // Without the field (an older screen) the article becomes automatic, the new default.
            'shipping_class_auto' => $this->boolean('auto', true),
            'shipping_switch_qty' => is_int($qty) && is_string($switchClass) ? $qty : null,
            'shipping_switch_class_id' => is_int($qty) && is_string($switchClass) ? $switchClass : null,
            'shipping_packaging_classes' => (string) json_encode((object) $this->packagingClasses()),
        ];
    }

    public function article(): Article
    {
        $article = $this->route('article');
        assert($article instanceof Article);

        return $article;
    }
}
