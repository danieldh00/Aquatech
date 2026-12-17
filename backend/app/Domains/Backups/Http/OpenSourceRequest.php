<?php

namespace App\Domains\Backups\Http;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * "Records terugzetten" step 1: open a backup as a read-only source next to the live data (for four hours).
 */
final class OpenSourceRequest extends FormRequest
{
    use ChecksPassword {
        after as passwordCheck;
    }
    use SourceRules;

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return $this->sourceRules();
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['source' => 'bron', 'name' => 'back-up', 'password' => 'wachtwoord'];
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
