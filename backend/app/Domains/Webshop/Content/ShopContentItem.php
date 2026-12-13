<?php

namespace App\Domains\Webshop\Content;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One editable part of the webshop content (ADR 0138): `site`, `menu` or `page:<slug>`, with draft, published and
 * previous version.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $key
 * @property array<string, mixed>|null $draft
 * @property array<string, mixed>|null $published
 * @property array<string, mixed>|null $previous
 * @property string|null $updated_by
 * @property string|null $published_by
 * @property CarbonImmutable|null $published_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class ShopContentItem extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'shop_content';

    /** Every column except the tenant. */
    public const array COLUMNS = ['id', 'key', 'draft', 'published', 'previous', 'updated_by', 'published_by', 'published_at', 'created_at', 'updated_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'draft' => 'array',
            'published' => 'array',
            'previous' => 'array',
            'published_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
