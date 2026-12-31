<?php

namespace App\Domains\Inquiries\Http;

use App\Domains\Inquiries\Inquiry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Query of the list of aanvragen: site, status (`open` = not closed, the default), kind, search text and page. */
final class ListInquiriesRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'site' => ['nullable', 'string', Rule::in(array_keys(Inquiry::SITES))],
            'status' => ['nullable', 'string', Rule::in(['open', 'alles', ...array_keys(Inquiry::STATUSES)])],
            'kind' => ['nullable', 'string', Rule::in(array_keys(Inquiry::KINDS))],
            'q' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    /**
     * @return array{site: string, status: string, kind: string, words: list<string>, page: int, per_page: int}
     */
    public function filter(): array
    {
        $status = $this->string('status')->toString();
        $words = preg_split('/\s+/u', $this->string('q')->trim()->toString(), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return [
            'site' => $this->string('site')->toString(),
            'status' => $status === '' ? 'open' : $status,
            'kind' => $this->string('kind')->toString(),
            'words' => array_slice($words, 0, 5),
            'page' => max(1, $this->integer('page', 1)),
            'per_page' => max(1, $this->integer('per_page', 25)),
        ];
    }
}
