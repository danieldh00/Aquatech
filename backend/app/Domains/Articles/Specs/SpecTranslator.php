<?php

namespace App\Domains\Articles\Specs;

use App\Domains\Purchasing\Documents\OrderDocumentFailed;
use Illuminate\Container\Attributes\Bind;

/**
 * Translates specification texts into Dutch with the AI service of the organisation (Melding: TAK-0641). The answer is only a
 * proposal: SpecDutch checks it. Tests bind a fake.
 */
#[Bind(AnthropicArticleSpecReader::class)]
interface SpecTranslator
{
    /**
     * @param  list<array{key: string, attribute: string, text: string}>  $texts  `attribute` is the name of the attribute
     * @return array{answer: array<mixed>, model: string, usage?: array{input: int, output: int, cache_read: int, cache_write: int}} ['texts' => [['key' => …, 'dutch' => …]]]
     *
     * @throws OrderDocumentFailed
     */
    public function translate(string $apiKey, string $model, array $texts): array;
}
