<?php

namespace App\Domains\Team;

use App\Models\User;
use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A role of the organisation: a named set of rights from the catalogue (Rights). Every role is a row, also the
 * default ones (ADR 0020).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $key
 * @property string $name
 * @property string|null $description
 * @property string $kind
 * @property list<string> $rights
 * @property bool $locked
 * @property bool $is_default
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class Role extends Model
{
    use BelongsToTenant, HasUuids;

    /** @var list<string> */
    protected $fillable = ['name', 'description', 'rights'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rights' => 'array',
            'locked' => 'boolean',
            'is_default' => 'boolean',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function isStaff(): bool
    {
        return $this->kind === Rights::KIND_STAFF;
    }
}
