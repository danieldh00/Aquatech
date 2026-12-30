<?php

namespace App\Domains\Backups\Http;

use App\Domains\Backups\BackupHost;
use App\Domains\Backups\BackupStatus;
use App\Domains\Backups\DiskUsage;
use App\Domains\Backups\DriveCheck;
use App\Domains\Backups\DriveClient;
use App\Domains\Backups\DriveSettings;
use App\Domains\Backups\KeyProof;
use App\Domains\Backups\RemoteCopy;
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
    public static function overview(ServerBackups $backups, DriveSettings $drive, BackupStatus $status, RestoreTest $restoreTest, DiskUsage $disk, BackupHost $host, RemoteCopy $copy): array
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
            // The copies at home (ADR 0184); null while they were never set up. Their keys are compared under host.keys_home.
            'copy' => ($last = $copy->last()) === null ? null : [...array_diff_key($last, ['master_key' => 0, 'app_key' => 0]), 'overdue' => $copy->overdue()],
            'host' => [
                'configured' => $host->configured(),
                'schedule' => $host->schedule(),
                'backups' => $host->backups(),
                // Only a stack with its own database (ADR 0165): dump + WAL + weekly full backup instead of the chains.
                'wal' => self::wal($host),
                // To compare with the copies in the vault; never a key itself (Melding: TAK-0539).
                'keys' => ['master' => $host->masterKeyFingerprint(), 'app' => KeyProof::fingerprint()],
                // Whether the machine at home holds the same keys (Melding: TAK-0581); null while there are no copies at home.
                'keys_home' => $last === null ? null : $copy->keys($host),
                'pending' => $host->pending(),
                'restore' => $host->restore(),
            ],
        ];
    }

    /**
     * What is waiting for Google Drive on a stack with a WAL archive, or null on a host with incremental chains.
     *
     * @return array{not_on_drive: int, not_on_drive_oldest_minutes: int, checked_at: string}|null
     */
    private static function wal(BackupHost $host): ?array
    {
        $wal = $host->walArchive();

        return $wal === null ? null : [
            'not_on_drive' => $wal['not_on_drive'],
            'not_on_drive_oldest_minutes' => $wal['not_on_drive_oldest_minutes'],
            'checked_at' => $wal['checked_at'],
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
