<?php

namespace App\Domains\Monitoring;

/**
 * The hosts a webhook or heartbeat of the monitoring may go to (ADR 0116). The app has no free way out: every
 * outgoing host is on the `uitgang` allowlist (ops/docker/web/egress.conf and the aliases in ops/compose.yaml,
 * ADR 0059). A new host = one line here plus a line in egress.conf and an alias in compose.yaml.
 */
final class MonitoringHosts
{
    /** Chat services that take a JSON POST with a `text` field. */
    public const array WEBHOOK = ['hooks.slack.com'];

    /** Healthchecks.io: a GET on the ping address, `/fail` appended for a failure. */
    public const array HEARTBEAT = ['hc-ping.com'];

    private const int MAX_URL_LENGTH = 500;

    /**
     * A usable address: https, a host from the list, no user or password in it, at most 500 characters. Else ''.
     *
     * @param  list<string>  $hosts
     */
    public static function clean(mixed $value, array $hosts): string
    {
        if (! is_string($value)) {
            return '';
        }
        $text = trim($value);
        if ($text === '' || strlen($text) > self::MAX_URL_LENGTH) {
            return '';
        }
        $parts = parse_url($text);
        if (! is_array($parts) || strtolower($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) {
            return '';
        }
        $host = strtolower($parts['host'] ?? '');

        return in_array($host, $hosts, true) ? $text : '';
    }
}
