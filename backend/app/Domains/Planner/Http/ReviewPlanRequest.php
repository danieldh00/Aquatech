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
        return [
            'action' => ['required', Rule::in(['approve', 'reopen'])],
            'revision' => ['required_if:action,approve', 'nullable', 'integer', 'min:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['revision.required_if' => 'Laad de pagina opnieuw en bekijk het plan nog een keer.'];
    }
}
