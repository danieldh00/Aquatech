<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\ArticleCode;
use App\Domains\Articles\ArticleText;
use App\Domains\Articles\Brand;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

/**
 * A new or changed brand. The code is only given for a new brand: once issued it never changes.
 */
final class BrandRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'code' => [$this->current() === null ? 'required' : 'prohibited', 'string', 'max:8'],
            'name' => ['required', 'string', 'max:80'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'archived' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty() || $this->current() !== null) {
                    return;
                }
                if (! ArticleCode::isGroupCode($this->code())) {
                    $validator->errors()->add('code', ArticleText::get('group_code_invalid'));
                } elseif (Brand::query()->where('code', $this->code())->exists()) {
                    $validator->errors()->add('code', ArticleText::get('group_code_taken', ['code' => $this->code()]));
                }
            },
        ];
    }

    public function current(): ?Brand
    {
        $brand = $this->route('brand');

        return $brand instanceof Brand ? $brand : null;
    }

    public function code(): string
    {
        return Str::upper($this->string('code')->trim()->toString());
    }
}
