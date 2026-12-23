<?php

namespace App\Domains\Articles\Composition\Http;

use App\Domains\Articles\Composition\CompositionInput;
use App\Domains\Articles\Composition\Compositions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * The parts and the fixed amount as they stand on the screen, not saved yet; `article` is the composed product itself
 * when it exists already.
 */
final class PreviewCompositionRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [...CompositionInput::rules(), 'article' => ['nullable', 'uuid']];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(Compositions $compositions): array
    {
        return [
            function (Validator $validator) use ($compositions): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }
                $problem = $compositions->problem($this->filled('article') ? $this->string('article')->toString() : null, false, CompositionInput::parts($this) ?? []);
                if ($problem !== null) {
                    $validator->errors()->add('components', $problem);
                }
            },
        ];
    }
}
