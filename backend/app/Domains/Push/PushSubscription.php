<?php

namespace App\Domains\Push;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One phone (browser) of a staff member that allowed push notifications (Melding: TAK-0146). `endpoint`, `p256dh` and
 * `auth` hold the encrypted values (APP_KEY); PushDevices reads and writes them. `endpoint_hash` finds the row again.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $user_id
 * @property string $endpoint_hash
 * @property string $endpoint
 * @property string $p256dh
 * @property string $auth
 * @property string $label
 * @property CarbonImmutable|null $last_sent_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class PushSubscription extends Model
{
    use BelongsToTenant, HasUuids;

    /** The columns without the encrypted values, for lists. */
    public const array DESCRIPTION = ['id', 'user_id', 'endpoint_hash', 'label', 'last_sent_at', 'created_at'];

    /** @var list<string> */
    protected $fillable = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_sent_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
