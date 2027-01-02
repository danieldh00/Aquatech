<?php

namespace App\Domains\Website\Builder\Http;

use App\Domains\Website\Builder\BuilderRefused;
use Illuminate\Foundation\Http\FormRequest;

/** The blocks of a page for its draft. Blocks::clean() drops everything it does not know, so only the outside is checked here. */
final class SaveLayoutRequest extends FormRequest
{
    /** Of one request, in bytes: the largest page, with room for how JSON writes it. */
    private const int MAX_BODY = 2_500_000;

    protected function prepareForValidation(): void
    {
        if (strlen($this->getContent()) > self::MAX_BODY) {
            throw BuilderRefused::tooLarge();
        }
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['blocks' => ['present', 'array'], ...LayoutActionRequest::SEEN];
    }

    /** @return array<array-key, mixed> */
    public function blocks(): array
    {
        $blocks = $this->input('blocks');

        return is_array($blocks) ? $blocks : [];
    }
}
