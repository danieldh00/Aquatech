<?php

namespace App\Domains\Webshop\Http\Accounts;

use App\Domains\Audit\AuditLog;
use App\Domains\Webshop\Accounts\AccountLimit;
use App\Domains\Webshop\Accounts\AccountLinks;
use App\Domains\Webshop\Http\ThrottleShopVisitors;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Confirms the address of a shop account with the signed link from the mail (ADR 0048). It does not sign in.
 */
final class VerifyEmailController
{
    public function __invoke(Request $request, AuditLog $audit): JsonResponse
    {
        if (AccountLimit::exceeded('shop-recovery:'.ThrottleShopVisitors::visitorOf($request), 10, 3600)) {
            return AccountLimit::refused();
        }
        $id = $request->input('id');
        $expires = $request->input('exp');
        $signature = $request->input('sig');
        $user = is_string($id) && preg_match('/^[0-9a-f-]{36}$/i', $id) === 1
            ? User::query()->select(['id', 'email', 'email_verified_at', 'disabled_at'])->whereKey($id)->first()
            : null;
        $valid = $user !== null && ! $user->isDisabled() && is_numeric($expires) && is_string($signature)
            && AccountLinks::verifies($user, (int) $expires, $signature);
        if (! $valid) {
            return new JsonResponse(['message' => __('webshop.verify_invalid'), 'code' => 'verify_invalid'], 422);
        }
        if ($user->email_verified_at === null) {
            $user->forceFill(['email_verified_at' => now()])->save();
            $audit->record('webshop.email_verified', $user->id, []);
        }

        return new JsonResponse(['message' => __('webshop.verify_done')]);
    }
}
