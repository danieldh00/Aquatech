<?php

namespace App\Domains\Articles\PumpCurves;

use App\Domains\Articles\Specs\AnthropicArticleSpecReader;
use App\Domains\Articles\Specs\ArticleSpecReader;
use App\Domains\Purchasing\Documents\OrderDocumentFailed;
use Illuminate\Container\Attributes\Bind;

/**
 * Reads the measuring points of pumps from the PDFs of an article with the AI service of the organisation (Melding:
 * TAK-0637). The answer is only a proposal: PumpCurveProposals checks it. Tests bind a fake.
 *
 * @phpstan-import-type SpecFile from ArticleSpecReader
 * @phpstan-import-type SpecTarget from ArticleSpecReader
 */
#[Bind(AnthropicArticleSpecReader::class)]
interface PumpCurveReader
{
    /**
     * @param  list<SpecFile>  $files
     * @param  list<SpecTarget>  $articles  the article, or the variants of an article group
     * @return array{answer: array<mixed>, model: string, usage?: array{input: int, output: int, cache_read: int, cache_write: int}}
     *
     * @throws OrderDocumentFailed
     */
    public function readCurves(string $apiKey, string $model, array $files, array $articles): array;
}
