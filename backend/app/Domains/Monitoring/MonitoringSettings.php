<?php

namespace App\Domains\Monitoring;

use App\Domains\Settings\Settings;

/**
 * The settings of the monitoring (ADR 0116), both internal (only through /api/admin/monitoring):
 * `monitoring` (on/off, recipients, webhook, heartbeat, reminders, muted checks and thresholds, as in
 * hub/backend/src/platform/monitoring-notify.js `sanitizeMonitoring`) and `monitoringState` (when the last round ran,
 * the last heartbeat, the last outcome per check and the cache of the costly external checks).
 *
 * @phpstan-type Thresholds array{backup_max_hours: int, disk_min_free_pct: int, disk_min_free_mb: int, errors_per_hour: int, db_slow_ms: int, queue_max_minutes: int}
 * @phpstan-type MonitoringConfig array{enabled: bool, recipients: list<string>, webhook_url: string, heartbeat_url: string, notify_recovery: bool, reminder_hours: int, muted: list<string>, thresholds: Thresholds}
 * @phpstan-type CheckResult array{status: string, severity: string, message: string, last_run_at: string}
 * @phpstan-type Heartbeat array{ok: bool, failed: bool, message: string, at: string}
 * @phpstan-type CachedResult array{fingerprint: string, at: string, ok: bool, severity: string, message: string}
 * @phpstan-type MonitoringState array{last_round_at: string, heartbeat: Heartbeat|null, results: array<string, CheckResult>, external: array<string, CachedResult>}
 */
final class MonitoringSettings
{
    public const string CONFIG = 'monitoring';

    public const string STATE = 'monitoringState';

    public const int MAX_RECIPIENTS = 5;

    public const int MAX_MUTED = 50;

    /** Thresholds of the platform checks: default, minimum, maximum (old names in comments). */
    public const array THRESHOLDS = [
        'backup_max_hours' => [36, 1, 720],     // backupMaxHours
        'disk_min_free_pct' => [10, 0, 90],     // diskMinFreePct
        'disk_min_free_mb' => [1024, 0, 1048576], // diskMinFreeMb
        'errors_per_hour' => [20, 1, 100000],   // errorsPerHour
        'db_slow_ms' => [2000, 50, 60000],      // dbSlowMs
        'queue_max_minutes' => [15, 1, 1440],   // new: oldest waiting job in the queue
    ];

    private const array OLD_THRESHOLDS = [
        'backupMaxHours' => 'backup_max_hours', 'diskMinFreePct' => 'disk_min_free_pct', 'diskMinFreeMb' => 'disk_min_free_mb',
        'errorsPerHour' => 'errors_per_hour', 'dbSlowMs' => 'db_slow_ms',
    ];

    public const string CHECK_KEY = '/^[a-z0-9][a-z0-9_.:-]{0,59}$/';

    public function __construct(private readonly Settings $settings) {}

    /**
     * @return MonitoringConfig
     */
    public function config(): array
    {
        return self::clean((new Settings)->array(self::CONFIG));
    }

    /**
     * @param  array<array-key, mixed>  $values  already validated fields; the rest stays
     * @return MonitoringConfig
     */
    public function save(array $values): array
    {
        $next = self::clean([...$this->config(), ...$values]);
        $this->settings->set(self::CONFIG, $next);

        return $next;
    }

    /**
     * @return MonitoringState
     */
    public function state(): array
    {
        $raw = (new Settings)->array(self::STATE);
        $heartbeat = is_array($raw['heartbeat'] ?? null) ? $raw['heartbeat'] : null;
        $results = [];
        foreach (is_array($raw['results'] ?? null) ? $raw['results'] : [] as $key => $result) {
            if (is_string($key) && is_array($result)) {
                $results[$key] = [
                    'status' => self::text($result['status'] ?? ''), 'severity' => self::text($result['severity'] ?? ''),
                    'message' => self::text($result['message'] ?? ''), 'last_run_at' => self::text($result['last_run_at'] ?? ''),
                ];
            }
        }
        $external = [];
        foreach (is_array($raw['external'] ?? null) ? $raw['external'] : [] as $key => $cached) {
            if (is_string($key) && is_array($cached)) {
                $external[$key] = [
                    'fingerprint' => self::text($cached['fingerprint'] ?? ''), 'at' => self::text($cached['at'] ?? ''),
                    'ok' => ($cached['ok'] ?? false) === true, 'severity' => self::text($cached['severity'] ?? ''),
                    'message' => self::text($cached['message'] ?? ''),
                ];
            }
        }

        return [
            'last_round_at' => self::text($raw['last_round_at'] ?? ''),
            'heartbeat' => $heartbeat === null ? null : [
                'ok' => ($heartbeat['ok'] ?? false) === true, 'failed' => ($heartbeat['failed'] ?? false) === true,
                'message' => self::text($heartbeat['message'] ?? ''), 'at' => self::text($heartbeat['at'] ?? ''),
            ],
            'results' => $results,
            'external' => $external,
        ];
    }

    /**
     * Stores part of the state; the rest stays.
     *
     * @param  array<string, mixed>  $patch
     */
    public function saveState(array $patch): void
    {
        $this->settings->set(self::STATE, [...$this->state(), ...$patch]);
    }

    /**
     * Takes the old setting `monitoring` over (ADR 0085), only when nothing is stored here yet. A webhook or heartbeat
     * address whose host is not on the allowlist stays empty (the outcome says so).
     *
     * @param  array<string, mixed>  $old  the old settings by key
     * @return array<string, string> old key => outcome
     */
    public function takeOver(array $old, bool $dryRun): array
    {
        if (! array_key_exists(self::CONFIG, $old)) {
            return [];
        }
        $value = $old[self::CONFIG];
        if (! is_array($value)) {
            return [self::CONFIG => 'ongeldig'];
        }
        if ($this->settings->isStored(self::CONFIG)) {
            return [self::CONFIG => 'al ingesteld'];
        }
        $thresholds = [];
        foreach (is_array($value['thresholds'] ?? null) ? $value['thresholds'] : [] as $name => $number) {
            if (is_string($name) && isset(self::OLD_THRESHOLDS[$name])) {
                $thresholds[self::OLD_THRESHOLDS[$name]] = $number;
            }
        }
        $config = self::clean([
            'enabled' => $value['enabled'] ?? true,
            'recipients' => $value['recipients'] ?? [],
            'webhook_url' => $value['webhookUrl'] ?? '',
            'heartbeat_url' => $value['heartbeatUrl'] ?? '',
            'notify_recovery' => $value['notifyRecovery'] ?? true,
            'reminder_hours' => $value['reminderHours'] ?? 24,
            'muted' => $value['muted'] ?? [],
            'thresholds' => $thresholds,
        ]);
        if (! $dryRun) {
            $this->settings->set(self::CONFIG, $config);
        }
        $dropped = [];
        if (is_string($value['webhookUrl'] ?? null) && trim($value['webhookUrl']) !== '' && $config['webhook_url'] === '') {
            $dropped[] = 'webhook';
        }
        if (is_string($value['heartbeatUrl'] ?? null) && trim($value['heartbeatUrl']) !== '' && $config['heartbeat_url'] === '') {
            $dropped[] = 'heartbeat';
        }

        return [self::CONFIG => $dropped === [] ? 'overgenomen' : 'overgenomen ('.implode(' en ', $dropped).' niet op de uitgangslijst, opnieuw instellen)'];
    }

    /**
     * Cleans a stored or entered value: missing or invalid fields get the default.
     *
     * @param  array<array-key, mixed>  $input
     * @return MonitoringConfig
     */
    public static function clean(array $input): array
    {
        $list = $input['recipients'] ?? [];
        if (is_string($list)) {
            $list = preg_split('/[\s,;]+/', $list) ?: [];
        }
        $recipients = [];
        foreach (is_array($list) ? $list : [] as $entry) {
            $address = is_string($entry) ? trim($entry) : '';
            if ($address === '' || filter_var($address, FILTER_VALIDATE_EMAIL) === false || strlen($address) > 200) {
                continue;
            }
            $known = array_map(strtolower(...), $recipients);
            if (in_array(strtolower($address), $known, true)) {
                continue;
            }
            $recipients[] = $address;
            if (count($recipients) >= self::MAX_RECIPIENTS) {
                break;
            }
        }
        $muted = [];
        foreach (is_array($input['muted'] ?? null) ? $input['muted'] : [] as $entry) {
            $key = is_string($entry) ? strtolower(trim($entry)) : '';
            if (preg_match(self::CHECK_KEY, $key) === 1 && ! in_array($key, $muted, true)) {
                $muted[] = $key;
            }
            if (count($muted) >= self::MAX_MUTED) {
                break;
            }
        }
        $raw = is_array($input['thresholds'] ?? null) ? $input['thresholds'] : [];
        $thresholds = [];
        foreach (self::THRESHOLDS as $key => [$default, $min, $max]) {
            $thresholds[$key] = self::bounded($raw[$key] ?? null, $default, $min, $max);
        }

        /** @var Thresholds $thresholds */
        return [
            'enabled' => ($input['enabled'] ?? true) !== false,
            'recipients' => $recipients,
            'webhook_url' => MonitoringHosts::clean($input['webhook_url'] ?? '', MonitoringHosts::WEBHOOK),
            'heartbeat_url' => MonitoringHosts::clean($input['heartbeat_url'] ?? '', MonitoringHosts::HEARTBEAT),
            'notify_recovery' => ($input['notify_recovery'] ?? true) !== false,
            'reminder_hours' => self::bounded($input['reminder_hours'] ?? null, 24, 0, 168),
            'muted' => $muted,
            'thresholds' => $thresholds,
        ];
    }

    private static function bounded(mixed $value, int $default, int $min, int $max): int
    {
        if (is_string($value) && is_numeric(trim($value))) {
            $value = (float) trim($value);
        }
        if (! is_int($value) && ! is_float($value)) {
            return $default;
        }
        if (is_float($value) && ! is_finite($value)) {
            return $default;
        }

        return max($min, min($max, (int) round($value)));
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
