<?php

namespace App\Domains\Notes;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * An own task or note of a staff member (Melding: TAK-0036), made in the mobile app. `photo` and `photo_thumb` hold the
 * encrypted bytes: read them only when the photo itself is served, never in a list.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $user_id
 * @property string $kind
 * @property string $body
 * @property CarbonImmutable|null $due_on
 * @property CarbonImmutable|null $done_at
 * @property string|null $photo_mime
 * @property string|null $photo
 * @property string|null $photo_thumb
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class Note extends Model
{
    use BelongsToTenant, HasUuids;

    public const string TASK = 'taak';

    public const string NOTE = 'notitie';

    /** The columns of a list, without the picture bytes. */
    public const array DESCRIPTION = ['id', 'user_id', 'kind', 'body', 'due_on', 'done_at', 'photo_mime', 'created_at'];

    /** @var list<string> */
    protected $fillable = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'due_on' => 'immutable_date',
            'done_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
