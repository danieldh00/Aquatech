<?php

namespace App\Models;

use App\Domains\Team\Rights;
use App\Domains\Team\Role;
use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * A user of AquaTech Hub. Authenticated via Sanctum SPA cookies.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $name
 * @property string $email
 * @property string|null $phone
 * @property string|null $role_id
 * @property CarbonImmutable|null $disabled_at
 * @property bool $must_change_password
 * @property array<string, mixed>|null $preferences
 * @property array{added: list<string>, removed: list<string>}|null $right_changes how this person differs from the role (TAK-0350)
 * @property string|null $username
 * @property-read Role|null $role
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property CarbonImmutable|null $two_factor_confirmed_at
 * @property string|null $microsoft_tenant_id
 * @property string|null $microsoft_object_id
 * @property string|null $microsoft_account
 * @property CarbonImmutable|null $microsoft_linked_at
 */
#[Fillable(['name', 'email', 'password', 'phone'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use BelongsToTenant, HasFactory, HasUuids, Notifiable, TwoFactorAuthenticatable;

    /**
     * Defaults so a freshly created model has these columns loaded (strict mode forbids missing attributes).
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'two_factor_secret' => null,
        'two_factor_recovery_codes' => null,
        'two_factor_confirmed_at' => null,
        'microsoft_tenant_id' => null,
        'microsoft_object_id' => null,
        'microsoft_account' => null,
        'microsoft_linked_at' => null,
        'phone' => null,
        'role_id' => null,
        'right_changes' => null,
        'disabled_at' => null,
        'must_change_password' => false,
    ];

    /** The role columns every reader needs; the relation never selects more (no SELECT *). */
    private const array ROLE_COLUMNS = ['roles.id', 'roles.key', 'roles.name', 'roles.kind', 'roles.rights', 'roles.locked'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'immutable_datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'immutable_datetime',
            'microsoft_linked_at' => 'immutable_datetime',
            'disabled_at' => 'immutable_datetime',
            'must_change_password' => 'boolean',
            'preferences' => 'array',
            'right_changes' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Role, $this>
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class)->select(self::ROLE_COLUMNS);
    }

    public function isDisabled(): bool
    {
        return $this->disabled_at !== null;
    }

    /**
     * The rights of the user: those of the role with the differences of this person, including what they need. A disabled
     * user or a user without a role has none. Reads the role relation: eager load it (`with('role')`) when working with
     * several users, and select `right_changes` along.
     *
     * @return list<string>
     */
    public function rights(): array
    {
        $role = $this->role;
        if ($this->isDisabled() || $role === null) {
            return [];
        }
        if ($role->kind === Rights::KIND_CUSTOMER) {
            return Rights::withNeeds($role->rights);
        }
        // A query that left the column out may never lift a restriction: look it up after all.
        if ($this->exists && ! array_key_exists('right_changes', $this->getAttributes())) {
            $this->setAttribute('right_changes', self::query()->whereKey($this->getKey())->first(['id', 'right_changes'])?->right_changes);
            $this->syncOriginalAttribute('right_changes');
        }

        return Rights::ofPerson($role->rights, $this->right_changes['added'] ?? [], $this->right_changes['removed'] ?? []);
    }

    public function hasRight(string $right): bool
    {
        return in_array($right, $this->rights(), true);
    }

    /**
     * True for a webshop customer: an account whose role is of the kind `klant`. Such an account only uses the webshop;
     * the app (/app and its API) refuses it (TAK-0170). An account without a role is not a customer (and has no rights).
     */
    public function isCustomer(): bool
    {
        return $this->role?->kind === 'klant';
    }
}
