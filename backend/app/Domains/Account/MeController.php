<?php

namespace App\Domains\Account;

use App\Domains\Auth\RequireConfirmedTwoFactor;
use App\Domains\CustomerNotes\CustomerNotes;
use App\Domains\Guides\GuideLibrary;
use App\Domains\Inquiries\Inquiries;
use App\Domains\Inquiries\Inquiry;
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
    public function __invoke(Request $request, Modules $modules, LastSeen $lastSeen, GuideLibrary $guides): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        // One query for the role; rights() and the fields below read the loaded relation.
        $role = $user->loadMissing('role')->role;

        $inquiries = $user->hasRight('klanten.inzien') ? Inquiries::toAnswer() : [];

        return new JsonResponse([
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'two_factor_enabled' => $user->two_factor_confirmed_at !== null,
            // The SPA sends the user to the 2FA setup while this is true: the API refuses everything else then.
            'two_factor_missing' => RequireConfirmedTwoFactor::isMissingFor($user),
            // Page the SPA opens on the first visit of a tab (Mijn profiel > Startpagina); '' = the overview.
            'start_page' => ProfileData::of($user)['start_page'],
            'role' => $role === null ? null : ['key' => $role->key, 'name' => $role->name, 'kind' => $role->kind],
            'rights' => $user->rights(),
            // Per module whether it works (Beheer > Modules); one query on the settings.
            'modules' => $modules->flags(),
            // Badge next to Nieuws in the sidebar: two small queries, none while the module is off.
            'news_unread' => $modules->isOn('nieuws') && $user->hasRight('nieuws.inzien') ? $lastSeen->unreadCount($user, $lastSeen->of($user)) : 0,
            // Badge next to Klantnotities (Melding: TAK-0343): open notes for this user; one count query, none without the right.
            'customer_notes_mine' => $modules->isOn('pwa-klantnotities') && $user->hasRight('klanten.inzien') ? CustomerNotes::mine($user) : 0,
            // Badges next to Aanvragen (Melding: TAK-0620): per site what waits for an answer; one count query, none without the right.
            'inquiries_shop' => $inquiries[Inquiry::SHOP] ?? 0,
            'inquiries_service' => $inquiries[Inquiry::SERVICE] ?? 0,
            // Test environment only (Melding: TAK-0401): the screens of each guide, for the button in the top bar.
            'guides' => $user->isCustomer() ? [] : array_column($guides->all(), 'screens'),
        ]);
    }
}
