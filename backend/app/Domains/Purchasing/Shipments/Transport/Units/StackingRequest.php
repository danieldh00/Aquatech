<?php

namespace App\Domains\Purchasing\Shipments\Transport\Units;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Pieces to tape together into one collo (Melding: TAK-0035): two or more, each with all three measures.
 */
final class StackingRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $measure = ['required', 'integer', 'min:1', 'max:'.ShipmentUnits::MAX_MM];

        return [
            'pieces' => ['required', 'array', 'min:2', 'max:'.ShipmentUnits::MAX_PIECES],
            'pieces.*' => ['array:length_mm,width_mm,height_mm'],
            'pieces.*.length_mm' => $measure,
            'pieces.*.width_mm' => $measure,
            'pieces.*.height_mm' => $measure,
        ];
    }

    /**
     * @return list<array{length_mm: int, width_mm: int, height_mm: int}>
     */
    public function pieces(): array
    {
        $pieces = [];
        foreach ($this->array('pieces') as $piece) {
            if (is_array($piece) && is_int($piece['length_mm'] ?? null) && is_int($piece['width_mm'] ?? null) && is_int($piece['height_mm'] ?? null)) {
                $pieces[] = ['length_mm' => $piece['length_mm'], 'width_mm' => $piece['width_mm'], 'height_mm' => $piece['height_mm']];
            }
        }

        return $pieces;
    }
}
