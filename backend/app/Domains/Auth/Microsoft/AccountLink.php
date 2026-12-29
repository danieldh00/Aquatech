<?php

namespace App\Domains\Auth\Microsoft;

use App\Domains\Audit\AuditLog;
use App\Domains\Auth\SecurityChangeMail;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * The link between a user and a Microsoft account. Only the owner of the account makes it, signed in and with password
 * and code; it is never made by e-mail address. The owner gets a mail about every change.
 */
final class AccountLink
{
    /** The columns without a link; also for whoever resets the second step of a user, because the link stands in for it. */
    public const array NONE = ['microsoft_tenant_id' => null, 'microsoft_object_id' => null, 'microsoft_account' => null, 'microsoft_linked_at' => null];

    public function __construct(private readonly AuditLog $audit) {}

    /** The full user on purpose: this model becomes the signed-in user. */
    public function find(MicrosoftIdentity $identity): ?User
    {
        return User::query()->where('microsoft_tenant_id', $identity->tenantId)->where('microsoft_object_id', $identity->objectId)->first();
    }

    /** @throws MicrosoftSignInError When another user already has this Microsoft account. */
    public function make(User $user, MicrosoftIdentity $identity): void
    {
        try {
            // In a transaction of its own (a savepoint inside another one), so a refused write leaves the connection usable.
            DB::transaction(fn () => $user->forceFill([
                'microsoft_tenant_id' => $identity->tenantId,
                'microsoft_object_id' => $identity->objectId,
                'microsoft_account' => $identity->account,
                'microsoft_linked_at' => now(),
            ])->save());
        } catch (UniqueConstraintViolationException) {
            throw new MicrosoftSignInError('taken');
        }
        $this->audit->record('account.microsoft_linked', $user->id);
        Mail::to($user->email)->queue(new SecurityChangeMail('Microsoft-account gekoppeld'));
    }

    public function remove(User $user): void
    {
        if ($user->microsoft_object_id === null) {
            return;
        }
        $user->forceFill(self::NONE)->save();
        $this->audit->record('account.microsoft_unlinked', $user->id);
        Mail::to($user->email)->queue(new SecurityChangeMail('Microsoft-account ontkoppeld'));
    }
}
