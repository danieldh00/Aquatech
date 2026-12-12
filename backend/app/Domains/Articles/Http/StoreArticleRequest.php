<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\ArticleCode;
use App\Domains\Articles\ArticleText;
use App\Domains\Articles\CodeRegistry;
use App\Domains\Articles\Kind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * A new article or article group. The code comes from a kind (BRAND.KIND.DIAMETER.THREAD, built here, never from the
 * browser) or is typed in for an article without a kind.
 */
final class StoreArticleRequest extends FormRequest
{
    private ?string $finalCode = null;

    private ?Kind $kind = null;

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            ...ArticleFields::rules(),
            'is_group' => ['nullable', 'boolean'],
            'sub_group_id' => ['nullable', 'uuid'],
            'diameter' => ['nullable', 'string', 'max:4'],
            'thread' => ['nullable', 'string', 'max:20'],
            'code' => ['nullable', 'string', 'max:40'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }
                ArticleFields::check($this, $validator, $this->isGroup(), null);
                $this->checkCode($validator);
            },
        ];
    }

    private function checkCode(Validator $validator): void
    {
        if ($this->filled('sub_group_id')) {
            $kind = Kind::query()->with('brand')->find($this->string('sub_group_id')->toString());
            if ($kind === null || $kind->archived_at !== null) {
                $validator->errors()->add('sub_group_id', ArticleText::get('kind_archived'));

                return;
            }
            $this->kind = $kind;
            $result = CodeRegistry::forKind($kind, $this->string('diameter')->toString(), $this->string('thread')->toString(), $this->isGroup());
            if (isset($result['error'])) {
                $validator->errors()->add($this->filled('thread') && ! str_contains($result['error'], 'diameter') ? 'thread' : 'diameter', $result['error']);

                return;
            }
            $code = $result['code'] ?? '';
        } else {
            $code = $this->string('code')->trim()->toString();
            if ($code === '') {
                $validator->errors()->add('code', ArticleText::get('code_or_kind'));

                return;
            }
            if (preg_match(ArticleCode::FREE_CODE_PATTERN, $code) !== 1) {
                $validator->errors()->add('code', ArticleText::get('code_invalid'));

                return;
            }
        }
        if (CodeRegistry::taken($code)) {
            $validator->errors()->add('code', ArticleText::get('code_taken', ['code' => $code]));

            return;
        }
        $this->finalCode = $code;
    }

    public function isGroup(): bool
    {
        return $this->boolean('is_group');
    }

    /** The code the article gets; only after validation. */
    public function code(): string
    {
        return $this->finalCode ?? '';
    }

    public function kind(): ?Kind
    {
        return $this->kind;
    }
}
