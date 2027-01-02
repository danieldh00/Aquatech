<?php

namespace App\Domains\Articles\SeriesVariants;

use App\Domains\Articles\Specs\AnthropicArticleSpecReader;
use App\Domains\Articles\Specs\ArticleSpecReader;
use App\Domains\Purchasing\Documents\OrderDocumentFailed;
use Illuminate\Container\Attributes\Bind;

/**
 * Names the variants of a series in the PDFs of a main product with the AI service of the organisation (Melding:
 * TAK-0639). The answer is only a proposal: MissingVariants checks it. Tests bind a fake.
 *
 * @phpstan-import-type SpecFile from ArticleSpecReader
 * @phpstan-import-type SpecTarget from ArticleSpecReader
 */
#[Bind(AnthropicArticleSpecReader::class)]
interface SeriesVariantReader
{
    /**
     * @param  list<SpecFile>  $files
     * @param  list<SpecTarget>  $articles  every variant that the main product has already
     * @param  bool  $withCurves  also the pump curves of the whole series, as `tables` in the answer (Melding: TAK-0668)
     * @return array{answer: array<mixed>, model: string, usage?: array{input: int, output: int, cache_read: int, cache_write: int}}
     *
     * @throws OrderDocumentFailed
     */
    public function readVariants(string $apiKey, string $model, array $files, array $articles, bool $withCurves = false): array;
}
