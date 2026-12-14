<?php

namespace App\Domains\SystemUpdate\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\SystemUpdate\SystemUpdate;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Validator;

/**
 * "Nu updaten": the build the screen showed and the own password again (an update restarts the application).
 */
final class InstallRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'version' => ['required', 'string', 'regex:'.SystemUpdate::BUILD],
            'password' => ['required', 'string', 'max:200'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['version' => 'versie', 'password' => 'wachtwoord'];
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
                    app(AuditLog::class)->record('update.wachtwoord_fout', $user instanceof User ? $user->id : null);
                    $validator->errors()->add('password', 'Je wachtwoord klopt niet.');
                }
            },
        ];
    }

    public function build(): string
    {
        return $this->string('version')->toString();
    }
}
