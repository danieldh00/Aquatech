<?php

namespace App\Domains\Quotes\Http;

use Illuminate\Foundation\Http\FormRequest;

/** POST /api/quotes/from-plan: the plan to make a quote of. */
final class QuoteFromPlanRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['plan_id' => ['required', 'uuid']];
    }
}
