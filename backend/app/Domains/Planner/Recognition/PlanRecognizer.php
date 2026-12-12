<?php

namespace App\Domains\Planner\Recognition;

use Illuminate\Container\Attributes\Bind;

/**
 * Reads a garden plan (one image) with the AI service of the organisation. Tests bind a fake.
 */
#[Bind(AnthropicPlanRecognizer::class)]
interface PlanRecognizer
{
    /**
     * @return array{answer: array<mixed>, model: string}
     *
     * @throws RecognitionFailed
     */
    public function recognize(string $apiKey, string $model, string $mediaType, string $base64, int $width, int $height): array;
}
