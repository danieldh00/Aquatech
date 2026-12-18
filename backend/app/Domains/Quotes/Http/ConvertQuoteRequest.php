<?php

namespace App\Domains\Quotes\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Body of "Omzetten naar bestelling" (TAK-0144): optionally the chosen quote lines with the quantity to convert
 * (hundredths, as the quote counts; without `lines` everything that is still open), and whether the customer gets the
 * order confirmation (default yes).
 */
final class ConvertQuoteRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'lines' => ['sometimes', 'array', 'max:500'],
            'lines.*.line_id' => ['required', 'uuid', 'distinct'],
            'lines.*.quantity_hundredths' => ['required', 'integer', 'min:0', 'max:100000000'],
            'mail' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * The chosen lines, or null for everything still open.
     *
     * @return list<array{line_id: string, quantity_hundredths: int}>|null
     */
    public function selection(): ?array
    {
        if (! $this->has('lines')) {
            return null;
        }
        $lines = [];
        foreach ((array) $this->input('lines', []) as $line) {
            if (is_array($line) && is_string($line['line_id'] ?? null) && is_numeric($line['quantity_hundredths'] ?? null)) {
                $lines[] = ['line_id' => $line['line_id'], 'quantity_hundredths' => (int) $line['quantity_hundredths']];
            }
        }

        return $lines;
    }

    public function mails(): bool
    {
        return ! $this->has('mail') || $this->boolean('mail');
    }
}
