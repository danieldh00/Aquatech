<?php

namespace App\Domains\Planner\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Input rules of UpdateSprinklerLibraryController.
 */
final class UpdateSprinklerLibraryRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['bodies' => ['present', 'array', 'max:500'], 'nozzles' => ['present', 'array', 'max:2000']];
    }
}
