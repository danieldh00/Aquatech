<?php

namespace App\Domains\Planner;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One own sprinkler body or nozzle of the organisation, on top of the standard library of the planner core.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $kind
 * @property string $key
 * @property array<string, mixed> $data
 * @property string|null $updated_by
 */
final class SprinklerEntry extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'sprinkler_library';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['data' => 'array', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }
}
