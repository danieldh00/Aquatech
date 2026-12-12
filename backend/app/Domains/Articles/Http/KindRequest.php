<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\ArticleCode;
use App\Domains\Articles\ArticleText;
use App\Domains\Articles\Brand;
use App\Domains\Articles\Kind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

/**
 * A new or changed kind, with or without a brand. Code and brand are only given for a new kind: once issued they
 * never change, because they are part of the article codes.
 */
final class KindRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $new = $this->current() === null;

        return [
            'code' => [$new ? 'required' : 'prohibited', 'string', 'max:8'],
            'brand_id' => [$new ? 'nullable' : 'prohibited', 'uuid'],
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

                    return;
                }
                $brandId = $this->brandId();
                if ($brandId !== null && ! Brand::query()->whereKey($brandId)->whereNull('archived_at')->exists()) {
                    $validator->errors()->add('brand_id', ArticleText::get('kind_archived'));

                    return;
                }
                $taken = Kind::query()->where('code', $this->code());
                $brandId === null ? $taken->whereNull('main_group_id') : $taken->where('main_group_id', $brandId);
                if ($taken->exists()) {
                    $validator->errors()->add('code', ArticleText::get('group_code_taken', ['code' => $this->code()]));
                }
            },
        ];
    }

    public function current(): ?Kind
    {
        $kind = $this->route('kind');

        return $kind instanceof Kind ? $kind : null;
    }

    public function code(): string
    {
        return Str::upper($this->string('code')->trim()->toString());
    }

    public function brandId(): ?string
    {
        return $this->filled('brand_id') ? $this->string('brand_id')->toString() : null;
    }
}
