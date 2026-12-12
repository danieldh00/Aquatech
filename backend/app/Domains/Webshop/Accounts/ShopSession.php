<?php

namespace App\Domains\Webshop\Accounts;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A sign-in of a shop account (ADR 0048). Only the SHA-256 of its token is stored.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $user_id
 * @property string $token_hash
 * @property CarbonImmutable $last_used_at
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class ShopSession extends Model
{
    use BelongsToTenant, HasUuids;

    /** Every token starts with this, so a leaked token is recognisable in a scan. */
    public const string PREFIX = 'sps_';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_used_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
