<?php

namespace App\Support\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Scopes a model to the current organisation: every query filters on tenant_id and every new row gets it.
 * Each domain model uses this trait; TenantColumnTest fails when a domain table has no tenant_id.
 *
 * @phpstan-require-extends Model
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope('tenant', static function (Builder $query): void {
            $query->where($query->qualifyColumn('tenant_id'), app(Tenancy::class)->id());
        });

        static::creating(static function (Model $model): void {
            if ($model->getAttribute('tenant_id') === null) {
                $model->setAttribute('tenant_id', app(Tenancy::class)->id());
            }
        });
    }
}
