<?php

namespace App\Domains\Quotes;

use App\Domains\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Crypt;
use Throwable;

/**
 * The public link of a quote (ADR 0070): `<app>/app/offerte#t=<token>`. Only the SHA-256 of the token is searched on;
 * the token itself is kept encrypted with the app key so staff can show the link again. The token never travels in
 * a query string: the page reads it from the fragment and sends it as the header `X-Offerte-Token`.
 *
 * A link expires 180 days after sharing, or 90 days after the end of validity when that is later (as in the old app).
 */
final class QuoteLink
{
    public const string PATH = '/app/offerte';

    public function __construct(private readonly Settings $settings) {}

    /** A new token for a quote; returns the plain token (only for the link). */
    public static function newToken(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function seal(string $token): string
    {
        return Crypt::encryptString($token);
    }

    /** The link of a quote, or null without an active link (or a token that cannot be read, such as an old one). */
    public function url(Quote $quote): ?string
    {
        if ($quote->share_hash === null || $quote->share_token_sealed === null) {
            return null;
        }
        try {
            $token = Crypt::decryptString($quote->share_token_sealed);
        } catch (Throwable) {
            return null;
        }

        return $this->base().self::PATH.'#t='.$token;
    }

    /** Scheme and host of the public address of the app (Beheer > Instellingen), else the app URL of the config. */
    public function base(): string
    {
        $address = $this->settings->string('appPublicUrl');
        if ($address === '') {
            $address = config()->string('app.url');
        }
        $parts = parse_url($address);
        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return '';
        }

        return $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
    }

    /**
     * The quote behind a token, over all of the quote rows of this organisation; null when unknown, deleted, archived,
     * expired or back in concept (unfinished changes are not for the customer). The tenant scope stays on: a public request runs in the one organisation (ADR 0011).
     */
    public static function find(string $token): ?Quote
    {
        if (preg_match('/^[A-Za-z0-9_-]{20,64}$/', $token) !== 1) {
            return null;
        }
        $quote = Quote::query()->select(Quote::COLUMNS)->where('share_hash', self::hash($token))
            ->whereNull('deleted_at')->whereNull('archived_at')->where('status', '<>', Quote::DRAFT)->first();
        if ($quote === null) {
            return null;
        }

        return self::expired($quote->shared_at, $quote->valid_until) ? null : $quote;
    }

    /** Whether a link shared at `$sharedAt` no longer opens (180 days after sharing, at least 90 days after the validity). */
    public static function expired(?CarbonImmutable $sharedAt, CarbonImmutable $validUntil): bool
    {
        $limit = $validUntil->addDays(90)->endOfDay();
        if ($sharedAt !== null && $sharedAt->addDays(180)->greaterThan($limit)) {
            $limit = $sharedAt->addDays(180);
        }

        return $limit->isPast();
    }
}
