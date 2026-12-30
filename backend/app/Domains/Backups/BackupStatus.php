<?php

namespace App\Domains\Backups;

use Carbon\CarbonImmutable;

/**
 * A short read-only summary of the back-ups (ADR 0114, 0115) for other parts of the app, such as the monitoring that
 * follows: the newest server dump and its age, the state of the Drive copy and the last check. Never a secret.
 *
 * @phpstan-type BackupSummary array{server: array{configured: bool, readable: bool, latest_name: string, latest_at: string, age_hours: int|null, stale: bool}, drive: array{connected: bool, enabled: bool, needs_reconnect: bool, last_ok_at: string, last_copy_at: string, last_fail_at: string, failing: bool}, check: array{enabled: bool, state: string, at: string}, restore_test: array{state: string, started_at: string, at: string, message: string}}
 */
final class BackupStatus
{
    public function __construct(
        private readonly ServerBackups $backups,
        private readonly DriveSettings $drive,
        private readonly RestoreTest $restoreTest,
    ) {}

    /**
     * @return BackupSummary
     */
    public function summary(): array
    {
        $latest = $this->backups->latest();
        $age = $latest === null ? null : (int) floor(CarbonImmutable::parse($latest['made_at'])->diffInHours(CarbonImmutable::now(), true));
        $state = $this->drive->state();
        $config = $this->drive->config();
        $check = $this->drive->check();
        $lastRun = $check['runs'][0] ?? null;
        $restore = $this->restoreTest->last();

        return [
            'server' => [
                'configured' => $this->backups->configured(),
                'readable' => $this->backups->directory() !== '',
                'latest_name' => $latest['name'] ?? '',
                'latest_at' => $latest['made_at'] ?? '',
                'age_hours' => $age,
                'stale' => $latest === null || $age >= ServerBackups::STALE_HOURS,
            ],
            'drive' => [
                'connected' => $this->drive->connected(),
                'enabled' => $config['enabled'],
                'needs_reconnect' => $state['needs_reconnect'],
                'last_ok_at' => $state['last_ok_at'],
                // last_ok_at also counts a connection test and a round without a new dump; this only a dump that is on Drive.
                'last_copy_at' => $state['uploaded'][0]['at'] ?? '',
                'last_fail_at' => $state['last_fail_at'],
                'failing' => $state['last_fail_at'] !== '' && $state['last_fail_at'] > $state['last_ok_at'],
            ],
            'check' => ['enabled' => $check['enabled'], 'state' => $lastRun['state'] ?? '', 'at' => $lastRun['finished_at'] ?? ''],
            'restore_test' => ['state' => $restore['state'] ?? '', 'started_at' => $restore['started_at'] ?? '', 'at' => $restore['finished_at'] ?? '', 'message' => $restore['message'] ?? ''],
        ];
    }
}
