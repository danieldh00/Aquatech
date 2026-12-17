<?php

namespace App\Domains\Backups\Http;

use App\Domains\Backups\BackupHost;
use App\Domains\Backups\BackupStatus;
use App\Domains\Backups\DiskUsage;
use App\Domains\Backups\DriveCheck;
use App\Domains\Backups\DriveClient;
use App\Domains\Backups\DriveSettings;
use App\Domains\Backups\RestoreTest;
use App\Domains\Backups\ServerBackups;
use Carbon\CarbonImmutable;

/**
 * The answers of the back-up screens (ADR 0114, 0115), with explicitly chosen fields: never a secret or token, only
 * whether one is set.
 */
final class BackupsView
{
    /** At most this many dumps in the list (pg-backup.sh keeps about 22 per schema). */
    private const int MAX_ITEMS = 120;

    /**
     * Beheer > Systeem > Back-ups: the server dumps, the Drive copy in short and the check of the copy.
     *
     * @return array<string, mixed>
     */
    public static function overview(ServerBackups $backups, DriveSettings $drive, BackupStatus $status, RestoreTest $restoreTest, DiskUsage $disk, BackupHost $host): array
    {
        $summary = $status->summary();

        return [
            'server' => [
                ...$summary['server'],
                'stale_hours' => ServerBackups::STALE_HOURS,
                'last_success_at' => $backups->lastSuccess()?->toIso8601String() ?? '',
                'items' => array_slice($backups->list(), 0, self::MAX_ITEMS),
            ],
            'drive' => $summary['drive'],
            'check' => self::check($drive),
            'restore_test' => $restoreTest->last(),
            'restore_test_history' => $restoreTest->history(),
            'disk' => $disk->last(),
            'host' => [
                'configured' => $host->configured(),
                'schedule' => $host->schedule(),
                'backups' => $host->backups(),
                'pending' => $host->pending(),
                'restore' => $host->restore(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function check(DriveSettings $drive): array
    {
        $check = $drive->check();
        $next = null;
        if ($check['enabled']) {
            $next = DriveCheck::lastDueAt($check['day'], $check['time'], CarbonImmutable::now())->addWeek()->toIso8601String();
        }

        return ['enabled' => $check['enabled'], 'day' => $check['day'], 'time' => $check['time'], 'next_at' => $next, 'runs' => $check['runs']];
    }

    /**
     * Beheer > Koppelingen > Google Drive.
     *
     * @return array<string, mixed>
     */
    public static function drive(DriveSettings $drive): array
    {
        $config = $drive->config();
        $state = $drive->state();

        return [
            'configured' => $drive->configured(),
            'connected' => $drive->connected(),
            'enabled' => $config['enabled'],
            'client_id' => $config['client_id'],
            'secret_set' => $drive->clientSecret() !== '',
            'redirect_uri' => $config['redirect_uri'],
            'default_redirect' => $drive->defaultRedirectUri(),
            'effective_redirect' => $drive->redirectUri(),
            'folder_name' => $config['folder_name'],
            'keep_days' => $config['keep_days'],
            'scope' => DriveClient::SCOPE,
            'state' => [
                'account' => $state['account'],
                'folder_name' => $state['folder_name'],
                'connected_at' => $state['connected_at'],
                'connected_by' => $state['connected_by'],
                'last_ok_at' => $state['last_ok_at'],
                'last_fail_at' => $state['last_fail_at'],
                'needs_reconnect' => $state['needs_reconnect'],
                'redirect_changed' => $state['redirect_changed'],
                'uploaded' => array_map(static fn (array $entry): array => ['name' => $entry['name'], 'size' => $entry['size'], 'at' => $entry['at']], array_slice($state['uploaded'], 0, 60)),
                'events' => $state['events'],
            ],
        ];
    }
}
