<?php

namespace App\Domains\Website\Settings;

use App\Domains\Archive\ConfirmIdentity;
use App\Domains\Audit\AuditLog;
use App\Domains\Mail\MailAccount;
use App\Domains\Settings\Spam\CaptchaSettings;
use App\Domains\Settings\Spam\CaptchaVerifier;
use App\Domains\Website\Admin\Field;
use App\Domains\Website\Builder\BuilderRefused;
use App\Domains\Website\Forms\RecipientsChangedMail;
use App\Domains\Website\Forms\Turnstile;
use App\Domains\Website\Transfer\WebsiteImport;
use App\Models\User;
use App\Support\Tenancy\Tenancy;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/** The tab Instellingen of the website: the contact form, the company in the footer, measuring, and Turnstile. */
final readonly class SettingsController
{
    private const int CONFIRMS_PER_MINUTE = 5;

    public function __construct(private Tenancy $tenancy, private WebsiteSettings $settings, private SettingsForms $forms, private Turnstile $turnstile, private MailAccount $account, private AuditLog $audit) {}

    /** GET /api/website/settings */
    public function index(): JsonResponse
    {
        return new JsonResponse([
            ...array_combine(SettingsForms::PARTS, array_map($this->part(...), SettingsForms::PARTS)),
            'turnstile' => $this->turnstile(),
            // Without it the aanvragen only show in the Hub.
            'can_mail' => $this->account->source() !== 'none',
        ]);
    }

    /** PUT /api/website/settings/{part} */
    public function update(SaveSettingsRequest $request, string $part): JsonResponse
    {
        WebsiteImport::mustBeDone();
        $user = self::user($request);
        // One at a time: otherwise two saves at once both see the version of before, and one puts back the recipients that the other changed.
        // No transaction around it: a wrong password would undo the count of the tries, which is in the database too.
        try {
            /** @var array{bool, list<string>, list<string>} $recipients */
            $recipients = Cache::lock('website-settings:'.$this->tenancy->id(), 30)->block(10, function () use ($request, $part, $user): array {
                $this->settings->reload();
                if ($request->string('version')->toString() !== $this->part($part)['version']) {
                    throw new BuilderRefused('changed_elsewhere', 'Iemand anders heeft dit intussen aangepast. Laad het opnieuw en voer je wijziging nog een keer in.', 409);
                }
                $values = $request->values();
                $old = $this->settings->recipients();
                $new = $part === SettingsForms::CONTACT ? WebsiteSettings::addresses($values[WebsiteSettings::RECIPIENTS] ?? '') : $old;
                $moved = array_diff($old, $new) !== [] || array_diff($new, $old) !== [];
                // An open session is not enough to take over the aanvragen of visitors, and who got them until now hears about it.
                if ($moved) {
                    self::confirm($user, $request);
                }
                DB::transaction(function () use ($values, $user, $part, $moved): void {
                    $this->settings->save($values);
                    $this->audit->record('website.settings_changed', $user->id, ['part' => $part, 'recipients_changed' => $moved]);
                });
                $this->settings->reload();

                return [$moved, $old, $new];
            });
        } catch (LockTimeoutException) {
            throw new BuilderRefused('busy', 'Iemand anders slaat op dit moment ook iets op. Probeer het zo nog een keer.', 409);
        }
        [$moved, $old, $new] = $recipients;
        if ($moved && $old !== [] && $this->account->source() !== 'none') {
            Mail::to($old)->queue(new RecipientsChangedMail($user->name, $new));
        }

        return new JsonResponse($this->part($part));
    }

    /** PUT /api/website/settings/turnstile: only a secret that Cloudflare knows. The site key proves itself with the first visitor, see Turnstile. */
    public function saveTurnstile(SaveTurnstileRequest $request, CaptchaVerifier $cloudflare): JsonResponse
    {
        WebsiteImport::mustBeDone();
        $secret = $request->string('secret')->toString();
        match ($cloudflare->checkSecret(CaptchaSettings::TURNSTILE, $secret)) {
            'ok' => null,
            'invalid' => throw ValidationException::withMessages(['secret' => 'Cloudflare kent deze geheime sleutel niet. Kopieer hem opnieuw.']),
            default => throw ValidationException::withMessages(['secret' => 'Cloudflare geeft nu geen antwoord. Probeer het over een minuut opnieuw.']),
        };
        $this->turnstile->save($request->string('key')->toString(), $secret);
        $this->audit->record('website.settings_changed', self::user($request)->id, ['part' => 'turnstile', 'on' => true]);

        return new JsonResponse($this->turnstile());
    }

    /** DELETE /api/website/settings/turnstile */
    public function removeTurnstile(Request $request): JsonResponse
    {
        WebsiteImport::mustBeDone();
        $this->turnstile->save('', '');
        $this->audit->record('website.settings_changed', self::user($request)->id, ['part' => 'turnstile', 'on' => false]);

        return new JsonResponse($this->turnstile());
    }

    /** As few tries as at the archive, while normal saves keep the limit of the route. */
    private static function confirm(User $user, Request $request): void
    {
        $key = "website-recipients:{$user->id}";
        if (RateLimiter::tooManyAttempts($key, self::CONFIRMS_PER_MINUTE)) {
            throw new ThrottleRequestsException;
        }
        RateLimiter::hit($key);
        ConfirmIdentity::check($user, $request->string('password')->toString(), $request->string('code')->toString());
    }

    /** @return array{fields: list<array<string, mixed>>, values: array<string, string>, version: string} */
    private function part(string $part): array
    {
        $fields = $this->forms->fields($part);
        $values = [];
        foreach ($fields as $field) {
            $values[$field->name] = $this->settings->get($field->name);
        }

        return [
            'fields' => array_map(static fn (Field $field): array => $field->toArray(false), $fields),
            'values' => $values,
            // Goes back with a save, so that nobody undoes what somebody else just changed.
            'version' => hash('sha256', json_encode($values, JSON_THROW_ON_ERROR)),
        ];
    }

    /** @return array{site_key: string, unproven: bool, problem: string|null, hosts: array<array-key, mixed>} The site key is on every page of the website, so it is no secret. */
    private function turnstile(): array
    {
        return [
            'site_key' => $this->turnstile->siteKey(),
            'unproven' => $this->turnstile->isUnproven(),
            'problem' => $this->turnstile->problem(),
            'hosts' => config()->array('website.real_hosts'),
        ];
    }

    private static function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
