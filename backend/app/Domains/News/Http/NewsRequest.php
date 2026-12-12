<?php

namespace App\Domains\News\Http;

use App\Domains\News\Audience;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Input for a new or changed message. The title becomes one line; the body keeps lines and paragraphs but no
 * control characters and at most one empty line in a row. `mail` only counts when placing a new message.
 */
final class NewsRequest extends FormRequest
{
    public const int TITLE_MAX = 120;

    public const int BODY_MAX = 4000;

    protected function prepareForValidation(): void
    {
        $clean = [];
        $title = $this->input('title');
        if (is_string($title)) {
            $clean['title'] = trim((string) preg_replace('/\s+/u', ' ', $title));
        }
        $body = $this->input('body');
        if (is_string($body)) {
            $body = str_replace(["\r\n", "\r"], "\n", $body);
            $body = (string) preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/u', '', $body);
            $clean['body'] = trim((string) preg_replace("/\n{3,}/", "\n\n", $body));
        }
        $this->merge($clean);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:'.self::TITLE_MAX],
            'body' => ['required', 'string', 'max:'.self::BODY_MAX],
            'audience' => ['required', 'string', Rule::in(Audience::ALL)],
            'pinned' => ['sometimes', 'boolean'],
            'mail' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['title' => 'titel', 'body' => 'bericht', 'audience' => 'doelgroep', 'pinned' => 'vastzetten', 'mail' => 'e-mail'];
    }

    public function title(): string
    {
        return $this->string('title')->toString();
    }

    public function body(): string
    {
        return $this->string('body')->toString();
    }

    public function audience(): string
    {
        return $this->string('audience')->toString();
    }

    public function pinned(): bool
    {
        return $this->boolean('pinned');
    }

    public function mail(): bool
    {
        return $this->boolean('mail');
    }
}
