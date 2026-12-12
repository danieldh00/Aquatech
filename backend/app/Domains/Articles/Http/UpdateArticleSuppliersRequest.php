<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleText;
use App\Domains\Suppliers\SupplierDirectory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * The suppliers of an article (the list replaces the old one): article number at the supplier, purchase price,
 * order multiple, lead time and at most one preferred supplier. An article group has none.
 */
final class UpdateArticleSuppliersRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'suppliers' => ['present', 'array', 'max:20'],
            'suppliers.*' => ['array:supplier_id,supplier_sku,cost_price_cents,order_qty,lead_days,preferred'],
            'suppliers.*.supplier_id' => ['required', 'uuid', 'distinct'],
            'suppliers.*.supplier_sku' => ['nullable', 'string', 'max:60'],
            'suppliers.*.cost_price_cents' => ['nullable', 'integer', 'min:0', 'max:10000000000'],
            'suppliers.*.order_qty' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'suppliers.*.lead_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'suppliers.*.preferred' => ['nullable', 'boolean'],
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
                if ($this->article()->is_group) {
                    $validator->errors()->add('suppliers', ArticleText::get('not_for_group'));

                    return;
                }
                $links = $this->links();
                if (count(array_filter($links, static fn (array $link): bool => $link['preferred'])) > 1) {
                    $validator->errors()->add('suppliers', ArticleText::get('preferred_once'));

                    return;
                }
                $ids = array_column($links, 'supplier_id');
                if (count(app(SupplierDirectory::class)->existing($ids)) !== count($ids)) {
                    $validator->errors()->add('suppliers', ArticleText::get('supplier_unknown'));
                }
            },
        ];
    }

    /**
     * @return list<array{supplier_id: string, supplier_sku: string, cost_price_cents: int|null, order_qty: int, lead_days: int|null, preferred: bool}>
     */
    public function links(): array
    {
        $links = [];
        foreach ($this->array('suppliers') as $row) {
            if (! is_array($row) || ! is_string($row['supplier_id'] ?? null)) {
                continue;
            }
            $links[] = [
                'supplier_id' => $row['supplier_id'],
                'supplier_sku' => is_string($row['supplier_sku'] ?? null) ? trim($row['supplier_sku']) : '',
                'cost_price_cents' => is_int($row['cost_price_cents'] ?? null) ? $row['cost_price_cents'] : null,
                'order_qty' => is_int($row['order_qty'] ?? null) ? $row['order_qty'] : 1,
                'lead_days' => is_int($row['lead_days'] ?? null) ? $row['lead_days'] : null,
                'preferred' => filter_var($row['preferred'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ];
        }

        return $links;
    }

    public function article(): Article
    {
        $article = $this->route('article');
        assert($article instanceof Article);

        return $article;
    }
}
