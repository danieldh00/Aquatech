<?php

namespace App\Domains\Articles\Specs;

use App\Domains\Purchasing\Documents\OrderDocumentFailed;
use Illuminate\Container\Attributes\Bind;

/**
 * Reads technical specifications from the supplier PDFs of an article with the AI service of the organisation. The
 * answer is only a proposal: SpecValidator keeps what the files prove. Tests bind a fake.
 */
#[Bind(AnthropicArticleSpecReader::class)]
interface ArticleSpecReader
{
    /**
     * @param  list<array{name: string, base64: string}>  $files
     * @return array{answer: array<mixed>, model: string, usage?: array{input: int, output: int, cache_read: int, cache_write: int}}
     *
     * @throws OrderDocumentFailed
     */
    public function read(string $apiKey, string $model, array $files): array;
}
