<?php

namespace App\Domains\Backups\Http;

use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Validator;

/**
 * Asks the own password again for a step that changes live data from a backup; a wrong password is audited.
 */
trait ChecksPassword
{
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
                    app(AuditLog::class)->record('herstel.wachtwoord_fout', $user instanceof User ? $user->id : null);
                    $validator->errors()->add('password', 'Je wachtwoord klopt niet.');
                }
            },
        ];
    }
}
