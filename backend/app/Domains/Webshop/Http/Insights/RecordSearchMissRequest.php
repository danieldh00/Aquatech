<?php

namespace App\Domains\Webshop\Http\Insights;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Input rules of RecordSearchMissController.
 */
final class RecordSearchMissRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['term' => ['required', 'string', 'max:200']];
    }
}
