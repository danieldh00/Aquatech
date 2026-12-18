<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Quotes\DocumentChain;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Input rules of DocumentChainController.
 */
final class DocumentChainRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'kind' => ['required', 'string', Rule::in(DocumentChain::KINDS)],
            'id' => ['required', 'uuid'],
        ];
    }
}
