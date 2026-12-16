<?php

namespace App\Domains\Webshop\Seo;

use App\Domains\Purchasing\Documents\OrderDocumentFailed;
use Illuminate\Container\Attributes\Bind;

/**
 * Proposes search keywords and a short description for search engines of an article with the AI service of the
 * organisation. The answer is only a proposal: SeoSuggestion cleans it and the admin decides. Tests bind a fake.
 */
#[Bind(AnthropicSeoSuggester::class)]
interface SeoSuggester
{
    /**
     * @param  array{code: string, name: string, brand: string|null, description: string, specifications: list<string>, keywords: string}  $facts
     * @return array{answer: array<mixed>, model: string, usage?: array{input: int, output: int, cache_read: int, cache_write: int}}
     *
     * @throws OrderDocumentFailed
     */
    public function suggest(string $apiKey, string $model, array $facts): array;
}
