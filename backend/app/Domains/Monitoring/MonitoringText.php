<?php

namespace App\Domains\Monitoring;

/**
 * Makes text safe for a notice, the screen and the incident table (ADR 0116): known secret shapes are masked, as in
 * hub/backend/src/platform/error-report.js (`redact`), and the text is cut to a maximum length. Never a secret in a
 * mail, webhook or row.
 */
final class MonitoringText
{
    /** @var array<string, string> pattern => replacement */
    private const array SECRET_PATTERNS = [
        // A password in a connection URL: postgres://user:password@host
        '~(\b[a-z][a-z0-9+.-]{0,30}://[^:/?#\s@]*:)[^@/\s]+@~i' => '$1***@',
        '~\b(Bearer|Basic)\s+[A-Za-z0-9._\~+/=-]{6,}~i' => '$1 ***',
        '~\bsk-ant-[A-Za-z0-9_-]{6,}~' => 'sk-ant-***',
        '~\b(live|test)_[A-Za-z0-9]{20,}~' => '$1_***',
        '~\b(ck|cs)_[a-f0-9]{20,}~i' => '$1_***',
        '~(password|passwd|wachtwoord|secret|token|api[_-]?key|access[_-]?code)(["\']?\s*[:=]\s*["\']?)[^\s"\',;&]+~i' => '$1$2***',
    ];

    /** Masks secrets and cuts the text to `$max` characters. */
    public static function redact(string $text, int $max): string
    {
        $clean = $text;
        foreach (self::SECRET_PATTERNS as $pattern => $replacement) {
            $clean = (string) preg_replace($pattern, $replacement, $clean);
        }

        return mb_substr(trim($clean), 0, $max);
    }

    /** One line (a title or the name of a check): no line breaks. */
    public static function line(string $text, int $max): string
    {
        return self::redact((string) preg_replace('/[\r\n]+/', ' ', $text), $max);
    }
}
