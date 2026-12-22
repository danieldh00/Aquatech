<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Quotes\Installation\InstallationInput;
use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteBook;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ArticleFactsRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'article_ids' => ['required', 'array', 'max:'.(QuoteBook::MAX_LINES + InstallationInput::MAX_PARTS)],
            'article_ids.*' => ['uuid'],
            'customer_id' => ['nullable', 'uuid'],
            'kind' => ['required', Rule::in(array_keys(Quote::KINDS))],
        ];
    }

    /**
     * @return list<string>
     */
    public function articleIds(): array
    {
        $ids = $this->validated('article_ids');

        return is_array($ids) ? array_values(array_filter($ids, is_string(...))) : [];
    }

    public function customerId(): ?string
    {
        return $this->filled('customer_id') ? $this->string('customer_id')->toString() : null;
    }

    public function withSurcharge(): bool
    {
        return $this->input('kind') === Quote::INSTALLATION;
    }
}
