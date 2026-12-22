<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Quotes\Quote;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A search word for the customer or article choice in the quote editor; for articles optionally the customer whose
 * price is shown.
 */
final class SearchRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return ['q' => ['nullable', 'string', 'max:100'], 'customer_id' => ['nullable', 'uuid'], 'kind' => ['nullable', Rule::in(array_keys(Quote::KINDS))]];
    }

    public function search(): string
    {
        return $this->string('q')->trim()->toString();
    }

    /** Whether the installation surcharge counts: on every quote but Handel. */
    public function withSurcharge(): bool
    {
        return $this->input('kind') !== Quote::TRADE;
    }

    /** The customer the article prices are for, if the quote has one. */
    public function customerId(): ?string
    {
        $id = $this->input('customer_id');

        return is_string($id) && $id !== '' ? $id : null;
    }
}
