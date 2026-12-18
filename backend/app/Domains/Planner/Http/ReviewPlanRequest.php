<?php

namespace App\Domains\Planner\Http;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Input rules of ReviewPlanController.
 */
final class ReviewPlanRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['action' => ['required', Rule::in(['approve', 'reopen'])]];
    }
}
