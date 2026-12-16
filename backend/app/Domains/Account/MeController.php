<?php

namespace App\Domains\Account;

use App\Domains\News\LastSeen;
use App\Domains\Settings\Modules;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Returns the signed-in user with role and rights (ADR 0020). Only the fields the SPA needs, never the full model.
 * The rights and the module switches are for showing and hiding in the SPA; the API checks them itself
 * (`right:<key>`, `module:<key>`).
 */
final class MeController
{
    public function __invoke(Request $request, Modules $modules, LastSeen $lastSeen): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        // One query for the role; rights() and the fields below read the loaded relation.
        $role = $user->loadMissing('role')->role;

        return new JsonResponse([
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            // The SPA sends a user with the right `beheer` to 2FA setup while this is false (RequireConfirmedTwoFactor).
            'two_factor_enabled' => $user->two_factor_confirmed_at !== null,
            // True while the user has to choose a new password first (RequirePasswordChange); the SPA opens that screen.
            'must_change_password' => $user->must_change_password,
            // Page the SPA opens on the first visit of a tab (Mijn profiel > Startpagina); '' = the overview.
            'start_page' => ProfileData::of($user)['start_page'],
            'role' => $role === null ? null : ['key' => $role->key, 'name' => $role->name, 'kind' => $role->kind],
            'rights' => $user->rights(),
            // Per module whether it works (Beheer > Modules); one query on the settings.
            'modules' => $modules->flags(),
            // Badge next to Nieuws in the sidebar: two small queries, none while the module is off.
            'news_unread' => $modules->isOn('nieuws') ? $lastSeen->unreadCount($user, $lastSeen->of($user)) : 0,
        ]);
    }
}
