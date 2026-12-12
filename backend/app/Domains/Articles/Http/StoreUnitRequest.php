<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\ArticleText;
use App\Domains\Articles\Unit;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

/**
 * A new unit (st, m, rol, ...): unique without capitals.
 */
final class StoreUnitRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return ['name' => ['required', 'string', 'max:20']];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isEmpty() && Unit::query()->whereRaw('lower(name) = ?', [Str::lower($this->name())])->exists()) {
                    $validator->errors()->add('name', ArticleText::get('unit_taken', ['name' => $this->name()]));
                }
            },
        ];
    }

    public function name(): string
    {
        return $this->string('name')->trim()->toString();
    }
}
