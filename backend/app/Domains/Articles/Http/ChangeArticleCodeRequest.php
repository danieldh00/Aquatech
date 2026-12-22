<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleCode;
use App\Domains\Articles\ArticleText;
use App\Domains\Articles\CodeChange\CodeChange;
use App\Domains\Team\Rights;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * The new code of an existing article (Melding: TAK-0083): only for admins, a valid code that no article has as code
 * or old number.
 */
final class ChangeArticleCodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->hasRight('artikelen.volledig');
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return ['code' => ['required', 'string', 'max:40']];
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
                $code = $this->newCode();
                if (preg_match(ArticleCode::FREE_CODE_PATTERN, $code) !== 1) {
                    $validator->errors()->add('code', ArticleText::get('code_invalid'));
                } elseif ($code === $this->article()->code) {
                    $validator->errors()->add('code', ArticleText::get('code_same'));
                } elseif (! CodeChange::free($code, $this->article()->id)) {
                    $validator->errors()->add('code', ArticleText::get('code_taken', ['code' => $code]));
                }
            },
        ];
    }

    public function newCode(): string
    {
        return $this->string('code')->trim()->toString();
    }

    public function article(): Article
    {
        $article = $this->route('article');
        assert($article instanceof Article);

        return $article;
    }
}
