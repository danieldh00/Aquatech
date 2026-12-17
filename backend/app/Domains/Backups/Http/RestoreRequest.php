<?php

namespace App\Domains\Backups\Http;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * "Volledig terugzetten": the backup, the own password again and the word TERUGZETTEN typed, because the live database
 * is replaced (the host first makes a safety backup and keeps the old data for seven days).
 */
final class RestoreRequest extends FormRequest
{
    use ChecksPassword {
        after as passwordCheck;
    }
    use SourceRules;

    public const string CONFIRM_WORD = 'TERUGZETTEN';

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [...$this->sourceRules(), 'confirm' => ['required', 'string', 'in:'.self::CONFIRM_WORD]];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['source' => 'bron', 'name' => 'back-up', 'password' => 'wachtwoord', 'confirm' => 'bevestiging'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['confirm.in' => 'Typ TERUGZETTEN om te bevestigen.'];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isEmpty()) {
                $this->checkSource($validator);
            }
        }, ...$this->passwordCheck()];
    }
}
