<?php

namespace App\Domains\Webshop\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Whether search engines may index the shop (ADR 0123).
 */
final class UpdateSeoRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['indexing' => ['required', 'boolean']];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['indexing' => 'zoekmachines'];
    }
}
