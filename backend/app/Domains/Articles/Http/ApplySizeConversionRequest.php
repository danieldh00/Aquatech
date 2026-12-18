<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Conversion\SizeConversion;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Input rules of ApplySizeConversionController.
 */
final class ApplySizeConversionRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['ids' => ['required', 'array', 'min:1', 'max:'.SizeConversion::MAX_ROWS], 'ids.*' => ['uuid', 'distinct']];
    }
}
