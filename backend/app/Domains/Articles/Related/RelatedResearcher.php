<?php

namespace App\Domains\Articles\Related;

use App\Domains\Purchasing\Documents\OrderDocumentFailed;
use Illuminate\Container\Attributes\Bind;

/**
 * Looks up on the internet which other articles fit with an article ("Past bij"), with the AI service of the
 * organisation (web search). The answer is only a proposal: RelatedValidator keeps what a page from the search results
 * proves and what exists in the assortment. Tests bind a fake.
 */
#[Bind(AnthropicRelatedResearcher::class)]
interface RelatedResearcher
{
    /**
     * @param  list<array{label: string, value: string}>  $fields  the source fields of the article
     * @return array{answer: array<mixed>, urls: list<string>, model: string, usage?: array{input: int, output: int, cache_read: int, cache_write: int}}
     *                                                                                                                                                   `urls` are the addresses the search really returned
     *
     * @throws OrderDocumentFailed
     */
    public function research(string $apiKey, string $model, array $fields): array;
}
