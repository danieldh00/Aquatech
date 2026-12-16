<?php

namespace App\Domains\Webshop\ShippingClasses\Http;

use App\Domains\Articles\Article;
use App\Domains\Webshop\ShippingClasses\ShippingClasses;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Validator;

/**
 * The shipping class of one article (Melding: TAK-0080, ADR 0152): its own class (null = follows article group or
 * category), an optional quantity switch (both fields or neither) and a class per packaging code (null = follows the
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
            'switch_qty' => ['present', 'nullable', 'integer', 'min:2', 'max:1000000', 'required_with:switch_class_id'],
            'switch_class_id' => ['present', 'nullable', 'uuid', 'required_with:switch_qty'],
            'packagings' => ['present', 'array', 'max:30'],
            'packagings.*' => ['array:code,shipping_class_id'],
            'packagings.*.code' => ['required', 'string', 'max:40', 'distinct'],
            'packagings.*.shipping_class_id' => ['present', 'nullable', 'uuid'],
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
                $classIds = array_values(array_filter([$this->input('shipping_class_id'), $this->input('switch_class_id'), ...array_values($this->packagingClasses())], is_string(...)));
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
     * The packaging classes that are set, as code => class id (a packaging that follows the article is left out).
     *
     * @return array<string, string>
     */
    public function packagingClasses(): array
    {
        $map = [];
        foreach ((array) $this->input('packagings', []) as $row) {
            if (is_array($row) && is_string($row['code'] ?? null) && is_string($row['shipping_class_id'] ?? null)) {
                $map[$row['code']] = $row['shipping_class_id'];
            }
        }

        return $map;
    }

    /**
     * The fields to store on the article.
     *
     * @return array{shipping_class_id: string|null, shipping_switch_qty: int|null, shipping_switch_class_id: string|null, shipping_packaging_classes: string}
     */
    public function fields(): array
    {
        // The integer rule also lets "20" through; read it as a number.
        $qty = filter_var($this->safe()->offsetGet('switch_qty'), FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE);
        $switchClass = $this->safe()->offsetGet('switch_class_id');
        $own = $this->safe()->offsetGet('shipping_class_id');

        return [
            'shipping_class_id' => is_string($own) ? $own : null,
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
