<?php

namespace App\Domains\Webshop\Http\Orders;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A search word for the customer or article choice of Nieuwe bestelling.
 */
final class EntrySearchRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return ['q' => ['nullable', 'string', 'max:100']];
    }

    public function search(): string
    {
        return $this->string('q')->trim()->toString();
    }
}
