<?php

namespace App\Domains\Webshop\Http;

use App\Domains\Webshop\KeywordLists;
use Illuminate\Foundation\Http\FormRequest;

/** The articles whose proposed keyword lists are taken over (at most KeywordLists::LIMIT ids). */
final class ApplyKeywordListsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['ids' => ['required', 'array', 'min:1', 'max:'.KeywordLists::LIMIT], 'ids.*' => ['required', 'uuid']];
    }
}
