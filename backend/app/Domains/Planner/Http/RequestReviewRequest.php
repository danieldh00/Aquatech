<?php

namespace App\Domains\Planner\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Input rules of RequestReviewController.
 */
final class RequestReviewRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['question' => ['nullable', 'string', 'max:500']];
    }
}
