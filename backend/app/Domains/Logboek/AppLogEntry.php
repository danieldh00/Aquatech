<?php

namespace App\Domains\Logboek;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One line of the Logboek (Beheer > Systeem). Written through AppLog, removed by the retention of log lines.
 *
 * @property string $id
 * @property string $tenant_id
 * @property CarbonImmutable $logged_at
 * @property string $level info, warn or error
 * @property string $source fout, traag, taak or bewaking
 * @property string $message
 * @property string|null $error_id
 * @property string|null $request_id
 * @property int|null $duration_ms
 * @property array<string, scalar|null>|null $data
 */
final class AppLogEntry extends Model
{
    use BelongsToTenant, HasUuids;

    public const array LEVELS = ['info', 'warn', 'error'];

    public const array SOURCES = ['fout', 'traag', 'taak', 'bewaking'];

    public $timestamps = false;

    protected $table = 'app_logs';

    /** @var list<string> */
    protected $fillable = ['logged_at', 'level', 'source', 'message', 'error_id', 'request_id', 'duration_ms', 'data'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['logged_at' => 'immutable_datetime', 'data' => 'array', 'duration_ms' => 'integer'];
    }
}
