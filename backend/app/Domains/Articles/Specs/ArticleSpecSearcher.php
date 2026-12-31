<?php

namespace App\Domains\Articles\Specs;

use App\Domains\Purchasing\Documents\OrderDocumentFailed;
use Illuminate\Container\Attributes\Bind;

/**
 * Searches the internet for the values of given attributes with the AI service of the organisation (Melding: TAK-0631).
 * The answer is only a proposal: SpecProposals checks it against the pages and the fields. Tests bind a fake.
 *
 * @phpstan-import-type SpecQuestion from ArticleSpecReader
 * @phpstan-import-type SpecTarget from ArticleSpecReader
 */
#[Bind(AnthropicArticleSpecSearcher::class)]
interface ArticleSpecSearcher
{
    /**
     * @param  list<SpecQuestion>  $attributes  the only attributes to look for
     * @param  list<SpecTarget>  $articles  the article, or the variants of an article group
     * @return array{answer: array<mixed>, urls: list<string>, model: string, usage?: array{input: int, output: int, cache_read: int, cache_write: int}}
     *                                                                                                                                                   `urls` are the addresses the search really returned
     *
     * @throws OrderDocumentFailed
     */
    public function search(string $apiKey, string $model, array $attributes, array $articles): array;
}
