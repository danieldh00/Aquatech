<?php

namespace App\Domains\Backups;

use RuntimeException;

/** A record from the backup that no longer fits the live data; the message is the reason for the user. */
final class RecordConflict extends RuntimeException {}
