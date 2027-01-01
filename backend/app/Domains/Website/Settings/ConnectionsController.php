<?php

namespace App\Domains\Website\Settings;

use App\Domains\Audit\AuditLog;
use App\Domains\Website\Clarity\ClarityApi;
use App\Domains\Website\Clarity\ClarityFailed;
use App\Domains\Website\Clarity\ClarityUpdate;
use App\Domains\Website\SearchConsole\SearchConsoleApi;
use App\Domains\Website\SearchConsole\SearchConsoleFailed;
use App\Domains\Website\Transfer\WebsiteImport;
use App\Domains\Website\WebsiteAddress;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/** Connects the website to Google Search Console and Microsoft Clarity, which give the figures of Websitecijfers. */
final readonly class ConnectionsController
{
    /** The property of the owner, with the most in it. The account only sees it when the owner added it as a user. */
    private const string DOMAIN = 'sc-domain:aquatechservice.nl';

    /** The property that the website makes itself otherwise. */
    private const string SITE = 'https://aquatechservice.nl/';

    public function __construct(private WebsiteSettings $settings, private SearchConsoleApi $google, private ClarityApi $clarity, private AuditLog $audit) {}

    /** GET /api/website/connections */
    public function index(): JsonResponse
    {
        return new JsonResponse($this->state());
    }

    /** PUT /api/website/connections/google: the key file of Google. Only the address and the key are kept, not the file. */
    public function saveGoogle(SaveGoogleKeyRequest $request, #[CurrentUser] User $user): JsonResponse
    {
        WebsiteImport::mustBeDone();
        ['email' => $email, 'key' => $key] = $request->account();
        try {
            $this->google->check($email, $key);
        } catch (SearchConsoleFailed $failed) {
            throw ValidationException::withMessages(['key' => $failed->getMessage()]);
        }
        $isSame = $email === $this->settings->get(WebsiteSettings::SEARCH_EMAIL);
        $this->settings->save([
            WebsiteSettings::SEARCH_EMAIL => $email, WebsiteSettings::SEARCH_KEY => $key, WebsiteSettings::SEARCH_SITE => '',
            WebsiteSettings::SEARCH_FILE => $isSame ? $this->settings->get(WebsiteSettings::SEARCH_FILE) : '',
        ]);

        return $this->changed($user, 'google', true);
    }

    /** POST /api/website/connections/google: takes the property of the owner when the account may read it, and otherwise proves that the site is ours. */
    public function connectGoogle(#[CurrentUser] User $user): JsonResponse
    {
        WebsiteImport::mustBeDone();
        try {
            $site = in_array(self::DOMAIN, $this->google->sites(), true) ? self::DOMAIN : self::SITE;
            if ($site === self::SITE) {
                // Google reads the file on the real site, which another server does not have.
                if (! WebsiteAddress::isLive()) {
                    throw ValidationException::withMessages(['site' => 'Koppelen kan pas als deze Hub aquatechservice.nl zelf toont.']);
                }
                $this->google->own(self::SITE);
            }
        } catch (SearchConsoleFailed $failed) {
            throw ValidationException::withMessages(['site' => $failed->getMessage()]);
        }
        $this->settings->save([WebsiteSettings::SEARCH_SITE => $site]);

        return $this->changed($user, 'google', true);
    }

    /** DELETE /api/website/connections/google */
    public function removeGoogle(#[CurrentUser] User $user): JsonResponse
    {
        WebsiteImport::mustBeDone();
        $this->settings->save(array_fill_keys([WebsiteSettings::SEARCH_EMAIL, WebsiteSettings::SEARCH_KEY, WebsiteSettings::SEARCH_SITE, WebsiteSettings::SEARCH_FILE], ''));

        return $this->changed($user, 'google', false);
    }

    /** PUT /api/website/connections/clarity: only a token that just worked. */
    public function saveClarity(SaveClarityTokenRequest $request, ClarityUpdate $update, #[CurrentUser] User $user): JsonResponse
    {
        WebsiteImport::mustBeDone();
        $token = $request->string('token')->toString();
        try {
            $sessions = $this->clarity->check($token);
        } catch (ClarityFailed $failed) {
            throw ValidationException::withMessages(['token' => $failed->getMessage()]);
        }
        $this->settings->save([WebsiteSettings::CLARITY_TOKEN => $token]);
        $update->waitForMidnight();
        $update->forgetError();

        return $this->changed($user, 'clarity', true, $sessions);
    }

    /** DELETE /api/website/connections/clarity: the kept figures stay. */
    public function removeClarity(#[CurrentUser] User $user): JsonResponse
    {
        WebsiteImport::mustBeDone();
        $this->settings->save([WebsiteSettings::CLARITY_TOKEN => '']);

        return $this->changed($user, 'clarity', false);
    }

    private function changed(User $user, string $part, bool $isOn, ?int $sessions = null): JsonResponse
    {
        $this->audit->record('website.settings_changed', $user->id, ['part' => $part, 'on' => $isOn]);

        return new JsonResponse($this->state($sessions));
    }

    /**
     * @param  int|null  $sessions  Visits that Clarity saw in the last three days, just after connecting
     * @return array<string, array<string, bool|int|string|null>> Never the keys themselves
     */
    private function state(?int $sessions = null): array
    {
        $email = $this->google->email();
        $project = preg_match('/@([a-z0-9-]+)\.iam\.gserviceaccount\.com$/D', $email, $match) === 1 ? '?project='.$match[1] : '';

        return [
            'google' => ['email' => $email, 'site' => $this->google->site(), 'enable_url' => 'https://console.cloud.google.com/apis/library/siteverification.googleapis.com'.$project],
            'clarity' => ['connected' => $this->clarity->isReady(), 'measures' => $this->settings->get(WebsiteSettings::CLARITY_ID) !== '', 'sessions' => $sessions],
        ];
    }
}
