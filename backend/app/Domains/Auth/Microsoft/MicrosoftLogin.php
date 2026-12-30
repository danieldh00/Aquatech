<?php

namespace App\Domains\Auth\Microsoft;

use App\Domains\Settings\Settings;
use Carbon\CarbonImmutable;

/**
 * The app registration for "Inloggen met Microsoft" of this organisation (ADR 0186, Beheer > Koppelingen > Microsoft
 * (inloggen)). It is another registration than the one of the mail: that one may send mail, this one may do nothing
 * but sign people in. Read once per instance.
 */
final readonly class MicrosoftLogin
{
    /** The page of the app Microsoft sends the browser back to; registered as redirect URI in Entra. */
    private const string RETURN_PATH = '/app/microsoft';

    public string $tenantId;

    public string $clientId;

    public string $clientSecret;

    /** An administrator left the second step to Microsoft: our own code is not asked, also when Microsoft reports none (ADR 0183). */
    public bool $trustsMfa;

    private string $secretUntil;

    public function __construct()
    {
        $settings = new Settings;
        $this->tenantId = mb_strtolower($settings->string('microsoftLoginTenantId'));
        $this->clientId = mb_strtolower($settings->string('microsoftLoginClientId'));
        $this->clientSecret = $settings->string('microsoftLoginSecret');
        $this->secretUntil = $settings->string('microsoftLoginSecretUntil');
        $this->trustsMfa = $settings->bool('microsoftLoginTrustMfa');
    }

    public function isOtherTenant(string $tenantId): bool
    {
        return mb_strtolower($tenantId) !== $this->tenantId;
    }

    /** Only with all three does the button show and do the routes work. */
    public function configured(): bool
    {
        return $this->tenantId !== '' && $this->clientId !== '' && $this->clientSecret !== '';
    }

    /** The day the client secret ends at Microsoft; null when unknown or not set up. */
    public function secretUntil(): ?CarbonImmutable
    {
        return $this->secretUntil === '' || ! $this->configured() ? null : CarbonImmutable::parse($this->secretUntil, 'Europe/Amsterdam');
    }

    /** Always from the configured address of the app, never from the request. */
    public static function redirectUri(): string
    {
        return rtrim(config()->string('app.url'), '/').self::RETURN_PATH;
    }
}
