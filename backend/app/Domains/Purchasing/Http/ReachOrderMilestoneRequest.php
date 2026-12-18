<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Purchasing\PurchaseOrderTimeline;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Input rules of ReachOrderMilestoneController.
 */
final class ReachOrderMilestoneRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'milestone' => ['required', 'string', Rule::in(array_keys(PurchaseOrderTimeline::MILESTONES))],
            'date' => ['nullable', 'date_format:Y-m-d', 'after:2000-01-01', 'before:2100-01-01'],
        ];
    }
}
