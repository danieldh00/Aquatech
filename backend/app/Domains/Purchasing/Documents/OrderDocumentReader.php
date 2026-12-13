<?php

namespace App\Domains\Purchasing\Documents;

use Illuminate\Container\Attributes\Bind;

/**
 * Reads a supplier document (order confirmation, pro forma or invoice as PDF) with the AI service of the organisation
 * (TAK-0021). The answer is only a proposal: OrderDocumentMatcher checks it and the user confirms before anything is
 * booked. Tests bind a fake.
 */
#[Bind(AnthropicOrderDocumentReader::class)]
interface OrderDocumentReader
{
    /**
     * @return array{answer: array<mixed>, model: string, usage?: array{input: int, output: int, cache_read: int, cache_write: int}}
     *
     * @throws OrderDocumentFailed
     */
    public function read(string $apiKey, string $model, string $pdfBase64): array;
}
