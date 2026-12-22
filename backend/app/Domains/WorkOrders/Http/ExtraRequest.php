<?php

namespace App\Domains\WorkOrders\Http;

use App\Domains\WorkOrders\WorkOrderExtra;
use App\Domains\WorkOrders\WorkOrderExtras;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A new or changed line of Meerwerk: an article with a quantity, or hours with what was done. Prices are never read here:
 * the server knows the price of the customer and the administrator sets the hourly rate when deciding.
 *
 * @phpstan-import-type ExtraInput from WorkOrderExtras
 */
final class ExtraRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $new = $this->isMethod('POST');

        return [
            'kind' => [$new ? 'required' : 'prohibited', 'string', Rule::in([WorkOrderExtra::ARTICLE, WorkOrderExtra::HOURS])],
            'article_id' => [$new ? 'required_if:kind,'.WorkOrderExtra::ARTICLE : 'prohibited', 'nullable', 'uuid'],
            'description' => ['nullable', 'string', 'max:500'],
            'quantity_hundredths' => ['required', 'integer', 'min:1', 'max:10000000'],
            'client_id' => ['nullable', 'string', 'max:64'],
        ];
    }

    /**
     * @return ExtraInput
     */
    public function extraInput(): array
    {
        return [
            'kind' => $this->string('kind')->toString(),
            'article_id' => $this->filled('article_id') ? $this->string('article_id')->toString() : null,
            'description' => $this->string('description')->trim()->toString(),
            'quantity_hundredths' => $this->integer('quantity_hundredths'),
            'client_id' => $this->filled('client_id') ? $this->string('client_id')->toString() : null,
        ];
    }
}
