<?php

namespace App\Domains\AiConnector\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The connections list: own connections, or with `all` (right beheer) those of everyone.
 */
final class ListConnectionsRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['all' => ['sometimes', 'boolean']];
    }

    public function wantsAll(): bool
    {
        return $this->boolean('all');
    }
}
