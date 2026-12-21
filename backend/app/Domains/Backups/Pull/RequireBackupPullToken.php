<?php

namespace App\Domains\Backups\Pull;

use App\Support\ApiToken\RequireHashedApiToken;

/** Gate of the backup pull API (ADR 0165): bearer token, 60 calls a minute; see RequireHashedApiToken. */
final class RequireBackupPullToken extends RequireHashedApiToken
{
    protected const string BUCKET = 'backup-pull';

    public function __construct(BackupPullToken $token)
    {
        parent::__construct($token);
    }
}
