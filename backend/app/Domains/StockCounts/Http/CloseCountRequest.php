<?php

namespace App\Domains\StockCounts\Http;

use App\Domains\StockCounts\CountText;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Close a count: what happens to lines not counted, whether the earlier quantity applies to lines still to recount,
 * and the password again (closing books the differences, as in the old application).
 */
final class CloseCountRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'open' => ['nullable', 'string', Rule::in(['nul', 'ongewijzigd'])],
            'accept_recounts' => ['nullable', 'boolean'],
            'password' => ['required', 'string', 'max:200'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }
                $user = $this->user();
                if (! $user instanceof User || ! Hash::check($this->string('password')->toString(), $user->password)) {
                    $validator->errors()->add('password', CountText::get('wrong_password'));
                }
            },
        ];
    }

    public function open(): ?string
    {
        return $this->filled('open') ? $this->string('open')->toString() : null;
    }

    public function acceptRecounts(): bool
    {
        return $this->boolean('accept_recounts');
    }
}
