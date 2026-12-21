<?php

namespace App\Domains\Backups\Pull;

use App\Support\ApiToken\HashedApiToken;

/**
 * The bearer token of the backup pull API (ADR 0165): the restore test on the home Proxmox (servertaak 0022) fetches
 * the newest backups and reports its result with it. Made in Beheer > Systeem > Back-ups > Hersteltest; only its hash
 * is stored. It opens nothing else.
 */
final class BackupPullToken extends HashedApiToken
{
    protected const string SETTING = 'backupPullApi';

    public const string CACHE_KEY = 'backup-pull:hash';

    protected const string COPY_FILE = 'backup-pull-token.sha256';
}
