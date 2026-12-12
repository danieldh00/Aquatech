<?php

namespace App\Domains\Account;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Returns the signed-in user. Only the columns the SPA needs, never the full model.
 */
final class MeController
{
    public function __invoke(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return new JsonResponse([
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            // The SPA sends the owner to 2FA setup while this is false (RequireConfirmedTwoFactor).
            'two_factor_enabled' => $user->two_factor_confirmed_at !== null,
        ]);
    }
}
