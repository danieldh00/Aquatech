<?php

namespace App\Domains\Webshop\Storefront\Models;

use App\Domains\Auth\RequireConfirmedTwoFactor;
use App\Domains\Webshop\Storefront\Forms\ShopVisitor;
use App\Models\User;
use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Http\Request;
use Illuminate\Session\SessionManager;
use Illuminate\Session\Store;

/**
 * Whether a shop visitor is signed in to the app as staff (Melding: TAK-0183), for the button "Naar het beheer" without a
 * shop account. The same answer as GET /api/shop/staff (ShowAppStaffController) that the old storefront asked: the app's
 * session cookie (the browser sends it to the shop, same origin) is read without starting a session for the shop page,
 * so nothing is written and no cookie is set. Only with the app's XSRF cookie present, as the storefront checked.
 */
final class AppStaffSession
{
    public function __construct(private readonly Encrypter $encrypter, private readonly SessionManager $sessions) {}

    /** The signed-in app account of this browser, or null. */
    public function user(Request $request): ?User
    {
        if (ShopVisitor::cookie($request, 'XSRF-TOKEN') === null) {
            return null;
        }
        $name = config()->string('session.cookie');
        $raw = ShopVisitor::cookie($request, $name);
        if ($raw === null || $raw === '') {
            return null;
        }
        try {
            $decrypted = $this->encrypter->decrypt(urldecode($raw), false);
        } catch (DecryptException) {
            return null;
        }
        if (! is_string($decrypted)) {
            return null;
        }
        $id = CookieValuePrefix::validate($name, $decrypted, $this->encrypter->getAllKeys());
        if (! is_string($id) || $id === '') {
            return null;
        }
        $shared = $this->sessions->driver();
        if (! $shared instanceof Store || ! $shared->isValidId($id)) {
            return null;
        }
        // A throwaway copy (same handler, serialization and encryption), emptied first: the shared store merges loaded
        // attributes into what an earlier request left there, so a session without login could inherit the login of
        // someone served before in the same worker.
        $store = clone $shared;
        $store->flush();
        $store->setId($id);
        $store->start();
        // The guard names its own session key, so the key never has to be rebuilt here.
        $guard = auth()->guard('web');
        if (! $guard instanceof SessionGuard) {
            return null;
        }
        $userId = $store->get($guard->getName());
        if (! is_string($userId) && ! is_int($userId)) {
            return null;
        }
        $user = User::query()->find($userId);

        return $user instanceof User ? $user : null;
    }

    /** The staff account (not a customer) this browser is signed in to the app with, or null. */
    public function staffUser(Request $request): ?User
    {
        $user = $this->user($request);

        return $user !== null && $this->isStaffUser($user) ? $user : null;
    }

    /**
     * Whether this app account counts as staff for the shop: enabled, not a customer, and not a user with `beheer` whose
     * mandatory 2FA is not confirmed yet (the app only lets such a user set up 2FA; Melding: TAK-0310).
     */
    public function isStaffUser(User $user): bool
    {
        return ! $user->isDisabled() && ! $user->isCustomer() && ! RequireConfirmedTwoFactor::isMissingFor($user);
    }
}
