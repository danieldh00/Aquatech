<?php

namespace App\Domains\StockCounts\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The lines of one location for blind counting.
 */
final class BlindLinesRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return ['location' => ['present', 'nullable', 'string', 'max:60']];
    }

    public function location(): string
    {
        return $this->string('location')->trim()->toString();
    }
}
