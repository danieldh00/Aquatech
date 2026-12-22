<?php

namespace App\Domains\Articles\Composition;

use App\Domains\Articles\Article;
use App\Domains\Stock\Quantity;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The fields `components` (parts with their quantity) and `composition_fixed_cents` of a request (Melding: TAK-0373),
 * shared by saving an article and by the preview of its amounts.
 *
 * @phpstan-import-type Part from Compositions
 */
final class CompositionInput
{
    private const int MAX_CENTS = 100_000_000_00;

    /**
     * @return array<string, list<mixed>>
     */
    public static function rules(): array
    {
        return [
            'components' => ['sometimes', 'nullable', 'array', 'list', 'max:'.Compositions::MAX_PARTS],
            'components.*' => ['array:article_id,quantity'],
            'components.*.article_id' => ['required', 'uuid'],
            'components.*.quantity' => ['required', 'numeric', 'gt:0', 'max:100000', 'decimal:0,4'],
            'composition_fixed_cents' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:'.self::MAX_CENTS],
        ];
    }

    /**
     * The parts of the request; null when the caller does not send them or sends null (they stay as they are).
     *
     * @return list<Part>|null
     */
    public static function parts(FormRequest $request): ?array
    {
        if ($request->input('components') === null) {
            return null;
        }
        $parts = [];
        foreach ($request->array('components') as $row) {
            if (is_array($row) && is_string($row['article_id'] ?? null) && is_numeric($row['quantity'] ?? null)) {
                $parts[] = ['article_id' => $row['article_id'], 'quantity' => Quantity::parse($row['quantity'])];
            }
        }

        return $parts;
    }

    /** Whether the article is a composed product once this request is saved. */
    public static function composed(FormRequest $request, ?string $articleId): bool
    {
        $parts = self::parts($request);

        return $parts !== null ? $parts !== [] : $articleId !== null && ArticleComponent::query()->where('article_id', $articleId)->exists();
    }

    /**
     * Turns the values of the article form into those of a composed product: the cost price comes from the parts, and in
     * price mode `onderdelen` the sale price too. Without parts that price mode does not exist.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public static function apply(FormRequest $request, array $values, bool $composed): array
    {
        if ($request->exists('composition_fixed_cents')) {
            $values['composition_fixed_cents'] = $composed ? $request->integer('composition_fixed_cents') : 0;
        }
        if ($composed) {
            unset($values['cost_price_cents'], $values['transport_cost_cents']);
            if (($values['price_mode'] ?? null) === Article::PRICE_PARTS) {
                unset($values['sale_price_cents']);
            }
        } elseif (($values['price_mode'] ?? null) === Article::PRICE_PARTS) {
            $values['price_mode'] = Article::PRICE_FIXED;
        }

        return $values;
    }
}
