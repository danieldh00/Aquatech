<?php

namespace App\Domains\Webshop\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A name for a new shop client, for example "Webshop apps01".
 */
final class StoreShopClientRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['name' => ['required', 'string', 'max:80']];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['name' => 'naam'];
    }

    public function name(): string
    {
        return trim($this->string('name')->toString());
    }
}
