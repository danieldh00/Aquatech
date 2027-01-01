<?php

namespace App\Domains\Articles\Specs;

use App\Domains\Purchasing\Documents\OrderDocumentFailed;
use Illuminate\Container\Attributes\Bind;

/**
 * Reads the values of given attributes from the PDFs and photos of an article with the AI service of the organisation.
 * `known` of a question: spellings of a text attribute that are in use already; `hints`: search terms and hints of the admin (Melding: TAK-0642). The answer is only a proposal: SpecProposals checks it against the sources and the fields. Tests bind a fake.
 *
 * @phpstan-type SpecFile array{key: string, kind: string, name: string, article: string, media_type: string, base64: string, document?: string}
 * @phpstan-type SpecQuestion array{key: string, name: string, type: string, unit: string, choices: list<string>, multiple: bool, known?: list<string>, hints?: string}
 * @phpstan-type SpecTarget array{key: string, text: string}
 */
#[Bind(AnthropicArticleSpecReader::class)]
interface ArticleSpecReader
{
    /**
     * @param  list<SpecFile>  $files  `article` is the key of the variant the file belongs to, empty when it is for the whole article
     * @param  list<SpecQuestion>  $attributes  the only attributes to look for
     * @param  list<SpecTarget>  $articles  the article, or the variants of an article group
     * @return array{answer: array<mixed>, model: string, usage?: array{input: int, output: int, cache_read: int, cache_write: int}}
     *
     * @throws OrderDocumentFailed
     */
    public function read(string $apiKey, string $model, array $files, array $attributes, array $articles): array;
}
