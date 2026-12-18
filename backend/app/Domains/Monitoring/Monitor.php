<?php

namespace App\Domains\Monitoring;

use App\Domains\Logboek\AppLog;
use App\Domains\Settings\Settings;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The monitoring (ADR 0116), after hub/backend/src/platform/monitoring.js: runs the checks that are due, keeps at most
 * one open incident per check and notifies (mail and webhook) when an incident opens, when it is still open after
 * `reminder_hours`, when it gets worse (warning to error) and when it is resolved. After every round the heartbeat
 * goes out (`/fail` while an error is open). A notice that fails is recorded in `notify_error`, never as a new
 * incident; nothing here throws into the scheduler.
 *
 * @phpstan-import-type MonitoringConfig from MonitoringSettings
 * @phpstan-import-type Check from MonitoringChecks
 * @phpstan-import-type Result from MonitoringChecks
 * @phpstan-import-type Outcome from MonitoringNotifier
 *
 * @phpstan-type RoundSummary array{ran: int, opened: int, resolved: int, grace?: bool, busy?: bool}
 * @phpstan-type CheckState array{key: string, title: string, status: string, severity: string, message: string, last_run_at: string, muted: bool, interval_minutes: int}
 */
final class Monitor
{
    public const string LOCK = 'monitoring:round';

    /** The scheduler starts the round only after this many seconds of uptime of its container. */
    public const int START_GRACE_SECONDS = 120;

    /** A round that comes a little early still counts (the scheduler runs every 5 minutes). */
    private const int INTERVAL_SLACK_SECONDS = 30;

    public const string SCREEN_PATH = '/app/beheer/systeem/bewaking';

    /** @var Closure(): (float|null) seconds since the container started, or null when unknown */
    private Closure $uptime;

    public function __construct(
        private readonly MonitoringSettings $settings,
        private readonly MonitoringChecks $checks,
        private readonly MonitoringNotifier $notifier,
    ) {
        $this->uptime = self::containerUptime(...);
    }

    /** Tests: pretend the container has been up for so many seconds. */
    public function withUptime(Closure $uptime): self
    {
        $this->uptime = $uptime;

        return $this;
    }

    /**
     * One round: the checks that are due (all with `force`), then the heartbeat. The first two minutes after the start
     * of the container only the heartbeat goes out, so a check does not report a half-started stack.
     *
     * @return RoundSummary
     */
    public function runRound(bool $force = false): array
    {
        $summary = ['ran' => 0, 'opened' => 0, 'resolved' => 0];
        $uptime = ($this->uptime)();
        if (! $force && $uptime !== null && $uptime < self::START_GRACE_SECONDS) {
            $this->heartbeat();

            return [...$summary, 'grace' => true];
        }
        $lock = Cache::lock(self::LOCK, 600);
        if (! $lock->get()) {
            return [...$summary, 'busy' => true];
        }
        try {
            $results = $this->settings->state()['results'];
            $now = CarbonImmutable::now();
            foreach ($this->checks->all() as $check) {
                $last = $results[$check['key']]['last_run_at'] ?? '';
                if (! $force && $last !== '' && CarbonImmutable::parse($last)->addSeconds($check['interval'] * 60 - self::INTERVAL_SLACK_SECONDS)->isAfter($now)) {
                    continue;
                }
                $outcome = $this->execute($check);
                $summary['ran']++;
                $summary['opened'] += $outcome['opened'] ? 1 : 0;
                $summary['resolved'] += $outcome['resolved'] ? 1 : 0;
            }
            $this->settings->saveState(['last_round_at' => CarbonImmutable::now()->toIso8601String()]);
        } finally {
            $lock->release();
        }
        $this->heartbeat();

        return $summary;
    }

    /**
     * Reports an event directly (ok = resolve), with the same notice rules as a check. Never throws.
     */
    public function report(string $key, bool $ok, string $title, string $severity = 'waarschuwing', string $message = ''): ?MonitorIncident
    {
        try {
            $result = $ok ? ['ok' => true] : ['ok' => false, 'severity' => $severity, 'message' => $message];

            return $this->apply($key, $title, $result)['incident'];
        } catch (Throwable $error) {
            Log::warning('[bewaking] Gebeurtenis niet vast te leggen.', ['controle' => $key, 'fout' => MonitoringText::redact($error->getMessage(), 300)]);

            return null;
        }
    }

    /**
     * The state per check for the screen: the last outcome, completed with the open incidents (also of events without
     * a check of their own).
     *
     * @return list<CheckState>
     */
    public function checkStates(): array
    {
        $config = $this->settings->config();
        $results = $this->settings->state()['results'];
        $open = MonitorIncident::query()->where('state', MonitorIncident::OPEN)->get(MonitorIncident::COLUMNS)->keyBy('check_key');
        $states = [];
        foreach ($this->checks->all() as $check) {
            $states[] = $this->stateOf($check['key'], $check['title'], $check['interval'], $results[$check['key']] ?? null, $open->get($check['key']), $config);
            $open->forget($check['key']);
        }
        foreach ($open as $incident) {
            $states[] = $this->stateOf($incident->check_key, $incident->title, 0, $results[$incident->check_key] ?? null, $incident, $config);
        }

        return $states;
    }

    /**
     * Sends a clearly marked test notice through every channel that is set; nothing is stored as an incident.
     *
     * @return array{mail: Outcome, webhook: Outcome, heartbeat: Outcome}
     */
    public function sendTest(): array
    {
        $config = $this->settings->config();
        $notice = MonitoringNotifier::compose('test', 'Testmelding van de bewaking', 'Als je dit leest, komen meldingen aan.', '', 'test', $this->link(), CarbonImmutable::now()->toIso8601String());

        return [
            'mail' => $this->notifier->mail($config['recipients'], $notice),
            'webhook' => $this->notifier->webhook($config['webhook_url'], $notice['payload']),
            'heartbeat' => $this->notifier->ping($config['heartbeat_url']),
        ];
    }

    /**
     * Pings the heartbeat address: `/fail` while an incident of severity `fout` is open. Nothing without an address or
     * with the monitoring off. Never throws.
     */
    public function heartbeat(): void
    {
        try {
            $config = $this->settings->config();
            if (! $config['enabled'] || $config['heartbeat_url'] === '') {
                return;
            }
            $failed = MonitorIncident::query()->where('state', MonitorIncident::OPEN)->where('severity', 'fout')->exists();
            $outcome = $this->notifier->ping($config['heartbeat_url'], $failed);
            $this->settings->saveState(['heartbeat' => [
                'ok' => $outcome['ok'], 'failed' => $failed, 'message' => $outcome['message'], 'at' => CarbonImmutable::now()->toIso8601String(),
            ]]);
        } catch (Throwable $error) {
            Log::warning('[bewaking] Heartbeat mislukt.', ['fout' => MonitoringText::redact($error->getMessage(), 200)]);
        }
    }

    /**
     * Removes resolved incidents resolved longer than `days` ago (logErrorRetentionDays, ADR 0117). Open ones stay.
     */
    public function prune(int $days): int
    {
        $deleted = MonitorIncident::query()
            ->where('state', MonitorIncident::RESOLVED)
            ->where('resolved_at', '<', CarbonImmutable::now()->subDays(max(1, $days)))
            ->delete();

        return is_int($deleted) ? $deleted : 0;
    }

    /**
     * @param  Check  $check
     * @return array{opened: bool, resolved: bool}
     */
    private function execute(array $check): array
    {
        $config = $this->settings->config();
        try {
            $result = ($check['run'])($config);
            if (! $result['ok'] && ($result['message'] ?? '') === '') {
                $result['message'] = 'Controle niet geslaagd.';
            }
        } catch (Throwable $error) {
            $result = ['ok' => false, 'severity' => 'waarschuwing', 'message' => 'Controle zelf mislukt: '.$error->getMessage()];
        }
        $results = $this->settings->state()['results'];
        $failed = ! $result['ok'];
        $results[$check['key']] = [
            'status' => ($result['skip'] ?? false) ? 'overgeslagen' : ($failed ? 'open' : 'ok'),
            'severity' => $failed ? self::severity($result['severity'] ?? '') : '',
            'message' => MonitoringText::redact($failed ? ($result['message'] ?? '') : ($result['info'] ?? ''), 500),
            'last_run_at' => CarbonImmutable::now()->toIso8601String(),
        ];
        $this->settings->saveState(['results' => $results]);
        try {
            $outcome = $this->apply($check['key'], $check['title'], $result);
        } catch (Throwable $error) {
            Log::error('[bewaking] Uitkomst niet vast te leggen.', ['controle' => $check['key'], 'fout' => MonitoringText::redact($error->getMessage(), 300)]);

            return ['opened' => false, 'resolved' => false];
        }

        return ['opened' => $outcome['opened'], 'resolved' => $outcome['resolved']];
    }

    /**
     * Opens, confirms or resolves the incident of a check and sends the notices by the rules (new, reminder, worse,
     * resolved).
     *
     * @param  Result  $result
     * @return array{incident: MonitorIncident|null, opened: bool, resolved: bool}
     */
    private function apply(string $key, string $title, array $result): array
    {
        $config = $this->settings->config();
        $silent = ! $config['enabled'] || in_array($key, $config['muted'], true);
        $now = CarbonImmutable::now();
        $open = MonitorIncident::query()->where('check_key', $key)->where('state', MonitorIncident::OPEN)->first(MonitorIncident::COLUMNS);

        if ($result['ok']) {
            if ($open === null) {
                return ['incident' => null, 'opened' => false, 'resolved' => false];
            }
            $open->forceFill(['state' => MonitorIncident::RESOLVED, 'resolved_at' => $now, 'last_at' => $now])->save();
            if (! ($result['skip'] ?? false) && $config['notify_recovery'] && ! $silent && $open->notified_at !== null) {
                $outcome = $this->notify($open, 'opgelost', $config);
                $open->forceFill(['resolved_notified_at' => $outcome['sent'] ? CarbonImmutable::now() : null, 'notify_error' => $outcome['error']])->save();
            }

            return ['incident' => $open, 'opened' => false, 'resolved' => true];
        }

        $severity = self::severity($result['severity'] ?? '');
        $message = MonitoringText::redact($result['message'] ?? '', 500);
        $cleanTitle = MonitoringText::line($title !== '' ? $title : $key, 200);
        $kind = null;
        $opened = false;
        if ($open === null) {
            try {
                $open = DB::transaction(fn (): MonitorIncident => MonitorIncident::query()->create([
                    'check_key' => $key, 'severity' => $severity, 'state' => MonitorIncident::OPEN, 'title' => $cleanTitle,
                    'message' => $message, 'first_at' => $now, 'last_at' => $now, 'occurrences' => 1,
                ]));
                $opened = true;
                $kind = 'open';
                app(AppLog::class)->record($severity === 'fout' ? 'error' : 'warn', 'bewaking', $cleanTitle.($message === '' ? '' : ': '.$message), data: ['controle' => $key]);
            } catch (UniqueConstraintViolationException) {
                // Another process was just earlier (unique index on the open incident): update that one.
                $raced = MonitorIncident::query()->where('check_key', $key)->where('state', MonitorIncident::OPEN)->firstOrFail(MonitorIncident::COLUMNS);
                $raced->forceFill(['last_at' => $now, 'occurrences' => $raced->occurrences + 1, 'message' => $message, 'title' => $cleanTitle])->save();

                return ['incident' => $raced, 'opened' => false, 'resolved' => false];
            }
        } else {
            $escalated = $open->severity === 'waarschuwing' && $severity === 'fout';
            $lastNotice = max($open->notified_at?->getTimestamp() ?? 0, $open->reminded_at?->getTimestamp() ?? 0);
            $open->forceFill(['severity' => $severity, 'last_at' => $now, 'occurrences' => $open->occurrences + 1, 'message' => $message, 'title' => $cleanTitle])->save();
            if ($escalated || $open->notified_at === null) {
                $kind = 'open';
            } elseif ($config['reminder_hours'] > 0 && $now->getTimestamp() - $lastNotice >= $config['reminder_hours'] * 3600) {
                $kind = 'herinnering';
            }
        }
        if ($kind !== null && ! $silent) {
            $outcome = $this->notify($open, $kind, $config);
            $sentAt = CarbonImmutable::now();
            // A notice that failed completely still counts as an attempt: else every round tries (and logs) again.
            $fields = ['notify_error' => $outcome['error']];
            if ($kind === 'open') {
                $fields += ['notified_at' => $sentAt, 'reminded_at' => null];
            } else {
                $fields['reminded_at'] = $sentAt;
            }
            $open->forceFill($fields)->save();
        }

        return ['incident' => $open, 'opened' => $opened, 'resolved' => false];
    }

    /**
     * Mail and webhook about an incident. Never throws.
     *
     * @param  MonitoringConfig  $config
     * @return array{sent: bool, error: string}
     */
    private function notify(MonitorIncident $incident, string $kind, array $config): array
    {
        try {
            $notice = MonitoringNotifier::compose($kind, $incident->title, $incident->message, $incident->severity, $incident->check_key, $this->link(), CarbonImmutable::now()->toIso8601String());
            $mail = $this->notifier->mail($config['recipients'], $notice);
            $webhook = $this->notifier->webhook($config['webhook_url'], $notice['payload']);
            $problems = [];
            if (! $mail['ok'] && ! $mail['skipped']) {
                $problems[] = 'Mail: '.$mail['message'];
            }
            if (! $webhook['ok'] && ! $webhook['skipped']) {
                $problems[] = 'Webhook: '.$webhook['message'];
            }
            $error = MonitoringText::redact(implode(' ', $problems), 300);
            if ($error !== '') {
                Log::warning('[bewaking] Melding niet (helemaal) verstuurd.', ['controle' => $incident->check_key, 'fout' => $error]);
            }

            return ['sent' => $mail['ok'] || $webhook['ok'], 'error' => $error];
        } catch (Throwable $error) {
            Log::warning('[bewaking] Melding mislukt.', ['fout' => MonitoringText::redact($error->getMessage(), 200)]);

            return ['sent' => false, 'error' => 'Melding mislukt (interne fout).'];
        }
    }

    /**
     * @param  array{status: string, severity: string, message: string, last_run_at: string}|null  $last
     * @param  MonitoringConfig  $config
     * @return CheckState
     */
    private function stateOf(string $key, string $title, int $interval, ?array $last, ?MonitorIncident $open, array $config): array
    {
        return [
            'key' => $key,
            'title' => $title,
            'status' => $open !== null ? 'open' : ($last['status'] ?? 'onbekend'),
            'severity' => $open !== null ? $open->severity : ($last['severity'] ?? ''),
            'message' => $open !== null ? $open->message : ($last['message'] ?? ''),
            'last_run_at' => $last['last_run_at'] ?? ($open?->last_at->toIso8601String() ?? ''),
            'muted' => in_array($key, $config['muted'], true),
            'interval_minutes' => $interval,
        ];
    }

    /** The link to the screen in a notice, from the public address of the app; empty without one. */
    private function link(): string
    {
        $parts = parse_url((new Settings)->string('appPublicUrl'));
        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return '';
        }

        return $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '').self::SCREEN_PATH;
    }

    private static function severity(string $severity): string
    {
        return $severity === 'fout' ? 'fout' : 'waarschuwing';
    }

    /**
     * Seconds since PID 1 of this container started (Linux /proc), or null when that cannot be read. `schedule:work`
     * starts a new process every minute, so the age of the own process says nothing; the container does.
     */
    private static function containerUptime(): ?float
    {
        $uptime = @file_get_contents('/proc/uptime');
        $stat = @file_get_contents('/proc/1/stat');
        if (! is_string($uptime) || ! is_string($stat)) {
            return null;
        }
        $afterName = strrchr($stat, ')');
        if ($afterName === false) {
            return null;
        }
        $fields = preg_split('/\s+/', trim(substr($afterName, 1))) ?: [];
        // Field 22 of /proc/<pid>/stat (starttime, in clock ticks) is the 20th after the name.
        $start = $fields[19] ?? null;
        if (! is_numeric($start)) {
            return null;
        }

        return (float) explode(' ', $uptime)[0] - (float) $start / 100;
    }
}
