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
            'suppliers.*' => ['array:supplier_id,supplier_sku,cost_price_cents,order_qty,lead_days,lead_days_min,preferred,supplier_product_name,supplier_note,packs'],
            'suppliers.*.supplier_id' => ['required', 'uuid', 'distinct'],
            'suppliers.*.supplier_sku' => ['nullable', 'string', 'max:60'],
            'suppliers.*.cost_price_cents' => ['nullable', 'integer', 'min:0', 'max:10000000000'],
            'suppliers.*.order_qty' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'suppliers.*.lead_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'suppliers.*.lead_days_min' => ['nullable', 'integer', 'min:0', 'max:365'],
            'suppliers.*.preferred' => ['nullable', 'boolean'],
            'suppliers.*.supplier_product_name' => ['nullable', 'string', 'max:200'],
            'suppliers.*.supplier_note' => ['nullable', 'string', 'max:1000'],
            'suppliers.*.packs' => ['nullable', 'array', 'max:5'],
            'suppliers.*.packs.*' => ['array:name,qty,supplier_sku,cost_price_cents'],
            'suppliers.*.packs.*.name' => ['required', 'string', 'max:60'],
            'suppliers.*.packs.*.qty' => ['required', 'integer', 'min:2', 'max:100000'],
            'suppliers.*.packs.*.supplier_sku' => ['nullable', 'string', 'max:60'],
            'suppliers.*.packs.*.cost_price_cents' => ['nullable', 'integer', 'min:0', 'max:10000000000'],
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
                foreach ($this->array('suppliers') as $row) {
                    $max = is_array($row) ? ($row['lead_days'] ?? null) : null;
                    $min = is_array($row) ? ($row['lead_days_min'] ?? null) : null;
                    if ($min !== null && ($max === null || $min > $max)) {
                        $validator->errors()->add('suppliers', ArticleText::get('lead_range_invalid'));

                        return;
                    }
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
     * @return list<array{supplier_id: string, supplier_sku: string, cost_price_cents: int|null, order_qty: int, lead_days: int|null, lead_days_min: int|null, preferred: bool, supplier_product_name: string, supplier_note: string, packs: list<array{name: string, qty: int, supplier_sku: string, cost_price_cents: int|null}>}>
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
                'lead_days_min' => is_int($row['lead_days'] ?? null) ? (is_int($row['lead_days_min'] ?? null) ? $row['lead_days_min'] : $row['lead_days']) : null,
                'preferred' => filter_var($row['preferred'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'supplier_product_name' => is_string($row['supplier_product_name'] ?? null) ? trim($row['supplier_product_name']) : '',
                'supplier_note' => is_string($row['supplier_note'] ?? null) ? trim($row['supplier_note']) : '',
                'packs' => $this->packsOf($row['packs'] ?? null),
            ];
        }

        return $links;
    }

    /**
     * @return list<array{name: string, qty: int, supplier_sku: string, cost_price_cents: int|null}>
     */
    private function packsOf(mixed $packs): array
    {
        $clean = [];
        foreach (is_array($packs) ? $packs : [] as $pack) {
            if (! is_array($pack) || ! is_string($pack['name'] ?? null) || ! is_int($pack['qty'] ?? null)) {
                continue;
            }
            $clean[] = [
                'name' => trim($pack['name']),
                'qty' => $pack['qty'],
                'supplier_sku' => is_string($pack['supplier_sku'] ?? null) ? trim($pack['supplier_sku']) : '',
                'cost_price_cents' => is_int($pack['cost_price_cents'] ?? null) ? $pack['cost_price_cents'] : null,
            ];
        }

        return $clean;
    }

    public function article(): Article
    {
        $article = $this->route('article');
        assert($article instanceof Article);

        return $article;
    }
}
