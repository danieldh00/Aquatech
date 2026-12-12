<?php

namespace App\Domains\Audit;

use Laravel\Fortify\Http\Responses\FailedPasswordConfirmationResponse as FortifyResponse;

/**
 * Fortify checks the password for /api/auth/user/confirm-password with guard->validate(), which fires no
 * Failed event. This response is the only hook, so it writes the audit entry (ASVS 7.1: failed re-authentication).
 */
final class FailedPasswordConfirmationResponse extends FortifyResponse
{
    public function __construct(private readonly AuditLog $audit) {}

    public function toResponse($request)
    {
        $userId = $request->user()?->getAuthIdentifier();
        $this->audit->record('auth.password_confirmation_failed', is_string($userId) ? $userId : null);

        return parent::toResponse($request);
    }
}
