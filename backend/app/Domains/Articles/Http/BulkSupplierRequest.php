<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\ArticleText;
use App\Domains\Articles\Bulk\BulkSupplier;
use App\Domains\Suppliers\SupplierDirectory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * One supplier for a selection of articles (Melding: TAK-0673). `mode` says what happens at an article that has another one.
 */
final class BulkSupplierRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'min:1', 'max:'.BulkSupplier::MAX],
            'ids.*' => ['required', 'uuid', 'distinct'],
            'supplier_id' => ['required', 'uuid'],
            'mode' => ['required', 'string', Rule::in([BulkSupplier::ADD, BulkSupplier::REPLACE])],
            'preview' => ['nullable', 'boolean'],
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
                $supplier = app(SupplierDirectory::class)->find($this->supplierId());
                if ($supplier === null || $supplier['archived']) {
                    $validator->errors()->add('supplier_id', ArticleText::get('bulk_supplier_unknown'));
                }
            },
        ];
    }

    /**
     * @return list<string>
     */
    public function ids(): array
    {
        return array_values(array_filter($this->array('ids'), is_string(...)));
    }

    public function supplierId(): string
    {
        return $this->string('supplier_id')->toString();
    }
}
