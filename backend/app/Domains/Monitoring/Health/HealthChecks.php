<?php

namespace App\Domains\Monitoring\Health;

use App\Domains\Backups\BackupStatus;
use App\Domains\Backups\RemoteCopy;
use App\Domains\Monitoring\MonitorIncident;
use App\Domains\Monitoring\MonitoringChecks;
use App\Domains\Monitoring\MonitoringSettings;
use App\Domains\Webshop\Storefront\Models\ShopModelSource;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Throwable;

/**
 * The answer of GET /health, contract v1 (Melding: TAK-0314): cheap checks of what the app needs, never business
 * logic and never a call to an outside service. The external services (mail, Mollie, Visma, DPD) are
 * covered by Bewaking, which checks them on its own schedule; an open error there makes this answer `degraded`.
 * Details are one short sentence without hostnames, addresses, paths, versions of dependencies or traces.
 *
 * @phpstan-type Check array{name: string, status: 'ok'|'degraded'|'down', detail?: string}
 * @phpstan-type Answer array{contract: int, status: 'ok'|'degraded'|'down', version: string, checks: list<Check>}
 */
final class HealthChecks
{
    public const array STATUSES = ['ok', 'degraded', 'down'];

    private const int MAX_CHECKS = 30;

    private const int MAX_NAME = 60;

    private const int MAX_DETAIL = 200;

    /** More waiting jobs than this is a backlog worth a look. */
    private const int QUEUE_BACKLOG = 1000;

    /** The heartbeat is written every minute; this much older means the scheduler is stuck or stopped. */
    private const int HEARTBEAT_MAX_SECONDS = 600;

    public function __construct(
        private readonly MonitoringSettings $monitoring,
        private readonly SchedulerHeartbeat $heartbeat,
        private readonly MonitoringChecks $bewaking,
        private readonly BackupStatus $backups,
        private readonly RemoteCopy $remoteCopy,
    ) {}

    /**
     * @return Answer
     */
    public function run(): array
    {
        try {
            $thresholds = $this->monitoring->config()['thresholds'];
        } catch (Throwable) {
            // The database is unreachable (its check says so): the Bewaking defaults.
            $thresholds = array_map(static fn (array $limits): int => $limits[0], MonitoringSettings::THRESHOLDS);
        }
        $checks = [];
        foreach ([
            'database' => fn (): array => $this->database(),
            'queue' => fn (): array => $this->queue($thresholds['queue_max_minutes']),
            'scheduler' => fn (): array => $this->scheduler(),
            'disk' => fn (): array => $this->disk($thresholds['disk_min_free_pct'], $thresholds['disk_min_free_mb']),
            'back-up' => fn (): array => $this->backup(),
            'back-up-kopie' => fn (): array => $this->backupCopy($thresholds['backup_max_hours']),
            'monitoring' => fn (): array => $this->monitoringIncidents(),
        ] as $name => $check) {
            $checks[] = self::guarded($name, $check);
        }
        $checks = array_slice($checks, 0, self::MAX_CHECKS);

        return [
            'contract' => 1,
            'status' => self::worst(array_column($checks, 'status')),
            'version' => ShopModelSource::version(),
            'checks' => $checks,
        ];
    }

    /**
     * Overall status: the worst of the checks.
     *
     * @param  list<'ok'|'degraded'|'down'>  $statuses
     * @return 'ok'|'degraded'|'down'
     */
    public static function worst(array $statuses): string
    {
        return in_array('down', $statuses, true) ? 'down' : (in_array('degraded', $statuses, true) ? 'degraded' : 'ok');
    }

    /**
     * Runs one check; a check that throws is `down` for the database and `degraded` for the rest, with a fixed
     * sentence instead of the error text.
     *
     * @param  Closure(): array{0: 'ok'|'degraded'|'down', 1?: string}  $check
     * @return Check
     */
    private static function guarded(string $name, Closure $check): array
    {
        try {
            $result = $check();
        } catch (Throwable) {
            $result = [$name === 'database' ? 'down' : 'degraded', 'The check could not be completed.'];
        }
        $answer = ['name' => mb_substr($name, 0, self::MAX_NAME), 'status' => $result[0]];
        if (isset($result[1]) && $result[1] !== '') {
            $answer['detail'] = mb_substr($result[1], 0, self::MAX_DETAIL);
        }

        return $answer;
    }

    /**
     * @return array{0: 'ok'|'down', 1?: string}
     */
    private function database(): array
    {
        try {
            DB::select('select 1');
        } catch (Throwable) {
            return ['down', 'The database does not answer.'];
        }

        return ['ok'];
    }

    /**
     * Waiting background jobs of the default queue: a job waiting longer than the Bewaking threshold or a large
     * backlog means the worker may not run. Mails wait, the app itself works: `degraded`.
     *
     * @return array{0: 'ok'|'degraded', 1?: string}
     */
    private function queue(int $maxMinutes): array
    {
        $queue = Queue::connection();
        $oldest = $queue->creationTimeOfOldestPendingJob();
        if (is_numeric($oldest)) {
            $minutes = intdiv(max(0, CarbonImmutable::now()->getTimestamp() - (int) $oldest), 60);
            if ($minutes > $maxMinutes) {
                return ['degraded', "A job has been waiting for {$minutes} minutes; the queue worker may not be running."];
            }
        }
        $waiting = $queue->pendingSize();
        if ($waiting > self::QUEUE_BACKLOG) {
            return ['degraded', "Backlog of {$waiting} jobs."];
        }

        return ['ok'];
    }

    /**
     * @return array{0: 'ok'|'degraded', 1?: string}
     */
    private function scheduler(): array
    {
        $seconds = $this->heartbeat->secondsSinceLastBeat();
        if ($seconds === null) {
            return ['degraded', 'The scheduler has not reported yet.'];
        }
        if ($seconds > self::HEARTBEAT_MAX_SECONDS) {
            $minutes = intdiv($seconds, 60);

            return ['degraded', "The scheduler last reported {$minutes} minutes ago."];
        }

        return ['ok'];
    }

    /**
     * Free space on the data volume (storage), with the Bewaking thresholds: below them `degraded`, below half of
     * them `down` (writes start to fail).
     *
     * @return array{0: 'ok'|'degraded'|'down', 1?: string}
     */
    private function disk(int $minPct, int $minMb): array
    {
        $free = @disk_free_space(storage_path());
        $total = @disk_total_space(storage_path());
        if ($free === false || $total === false || $total <= 0) {
            return ['degraded', 'Free disk space could not be measured.'];
        }
        $freeMb = (int) floor($free / 1048576);
        $freePct = $free / $total * 100;
        $text = sprintf('%d MB free (%.1f%%).', $freeMb, $freePct);
        if ($freePct < $minPct / 2 || $freeMb < $minMb / 2) {
            return ['down', 'Disk almost full: '.$text];
        }
        if ($freePct < $minPct || $freeMb < $minMb) {
            return ['degraded', 'Little disk space: '.$text];
        }

        return ['ok'];
    }

    /**
     * The backups on the server, by the limits of Bewaking (Melding: TAK-0579). The names of this check and the next are
     * those of the owner's other site. The app itself works without a backup, so never `down`. Warnings about the WAL
     * archive are left out: they are about the copy on Google Drive or a slower restore, not about a missing backup.
     *
     * @return array{0: 'ok'|'degraded', 1?: string}
     */
    private function backup(): array
    {
        $outcomes = $this->bewaking->serverBackups();
        $last = self::moment($this->backups->summary()['server']['latest_at']);
        $none = array_filter($outcomes, static fn (array $outcome): bool => ! ($outcome['skip'] ?? false)) === [];
        $problem = match (true) {
            $none => 'No backup is set up on this server.',
            ! $outcomes['dump']['ok'] => 'The nightly backup is missing or too old.',
            ! $outcomes['schedule']['ok'] => 'The backup schedule stopped, or its last backup failed, was skipped or is overdue.',
            ! $outcomes['archive']['ok'] && ($outcomes['archive']['severity'] ?? '') === 'fout' => 'Restoring to the minute is not assured: the archive of changes, its base backup or the trial restore has an error.',
            default => '',
        };

        return [$problem === '' ? 'ok' : 'degraded', trim($problem.($last === '' ? '' : " Last backup: {$last}."))];
    }

    /**
     * The copies outside the server: on the Proxmox at home and on Google Drive, each only when it is in use. Without a
     * copy that succeeded at least once this is never `ok`. Bewaking has no age limit for Drive (a round that stopped
     * leaves no failure behind), so the limit of the backup itself counts here.
     *
     * @return array{0: 'ok'|'degraded', 1?: string}
     */
    private function backupCopy(int $maxHours): array
    {
        $outcomes = $this->bewaking->backupCopies();
        $onDrive = $this->backups->summary()['drive']['last_copy_at'];
        $driveOld = $onDrive !== '' && CarbonImmutable::parse($onDrive)->lessThan(CarbonImmutable::now()->subHours($maxHours));
        $copies = [
            'Proxmox' => [$outcomes['home'], $outcomes['home']['ok'], $this->remoteCopy->last()['last_ok_at'] ?? ''],
            'Google Drive' => [$outcomes['drive'], $outcomes['drive']['ok'] && ! $driveOld, $onDrive],
        ];
        $status = 'ok';
        $details = [];
        foreach ($copies as $name => [$outcome, $fine, $lastOk]) {
            if ($outcome['skip'] ?? false) {
                continue;
            }
            $good = $fine && $lastOk !== '';
            $status = $good ? $status : 'degraded';
            $details[] = $name.($good ? '' : ' failed or too old').', last good copy: '.($lastOk === '' ? 'none yet' : self::moment($lastOk)).'.';
        }

        return $details === [] ? ['degraded', 'No copy outside this server is set up yet.'] : [$status, implode(' ', $details)];
    }

    /** A moment as the owner reads it (Dutch time), or an empty string. */
    private static function moment(string $at): string
    {
        return $at === '' ? '' : CarbonImmutable::parse($at)->timezone('Europe/Amsterdam')->format('d-m-Y H:i');
    }

    /**
     * Open errors of Bewaking (mail, payments, accounting, shipping, back-ups, ...), read from its incident table:
     * no outside call here. Warnings are left out.
     *
     * @return array{0: 'ok'|'degraded', 1?: string}
     */
    private function monitoringIncidents(): array
    {
        $keys = MonitorIncident::query()->where('state', MonitorIncident::OPEN)->where('severity', 'fout')
            ->orderBy('check_key')->limit(10)->pluck('check_key')->filter(static fn (mixed $key): bool => is_string($key))->all();
        if ($keys === []) {
            return ['ok'];
        }

        return ['degraded', 'Open errors in Bewaking: '.implode(', ', $keys).'.'];
    }
}
