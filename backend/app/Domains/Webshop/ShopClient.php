<?php

namespace App\Domains\Webshop;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A client of the webshop API: the server-rendered shop (ADR 0015, ADR 0045). Only the SHA-256 of its token is stored.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $name
 * @property string $token_hash
 * @property string $token_hint
 * @property CarbonImmutable|null $last_used_at
 * @property CarbonImmutable|null $revoked_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class ShopClient extends Model
{
    use BelongsToTenant, HasUuids;

    /** Every token starts with this, so a leaked token is recognisable in a scan. */
    public const string PREFIX = 'shp_';

    /** The columns every reader needs; never SELECT *. */
    public const array COLUMNS = ['id', 'name', 'token_hint', 'last_used_at', 'revoked_at', 'created_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_used_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
