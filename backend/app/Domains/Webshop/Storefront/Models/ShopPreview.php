<?php

namespace App\Domains\Webshop\Storefront\Models;

use Illuminate\Http\Request;

/**
 * The concept preview of the shop content (`?voorbeeld=1`, Melding: TAK-0203): the button "Voorbeeld" in Beheer >
 * Webshop-inhoud opens the shop with it, and a staff member with the right `webshop.inzien` who is signed in to the app then sees
 * the drafts of the header, footer, menu and pages before the published version (only with the mandatory 2FA confirmed,
 * Melding: TAK-0310) (ShopContent::forShop with preview), as
 * the old storefront did (isPreview in storefront.js). Anyone else gets the published shop; the query is ignored. A
 * preview page is never stored, indexed or measured.
 */
final class ShopPreview
{
    /** The request attribute that keeps the answer for the rest of the request. */
    private const string ATTRIBUTE = 'shop_preview';

    public function __construct(private readonly AppStaffSession $appStaff) {}

    /** Whether this request shows the concept content. */
    public function active(Request $request): bool
    {
        $known = $request->attributes->get(self::ATTRIBUTE);
        if (is_bool($known)) {
            return $known;
        }
        $active = false;
        if ($request->query('voorbeeld') === '1') {
            $user = $this->appStaff->user($request);
            $active = $user !== null && $this->appStaff->isStaffUser($user) && $user->hasRight('webshop.inzien');
        }
        $request->attributes->set(self::ATTRIBUTE, $active);

        return $active;
    }
}
