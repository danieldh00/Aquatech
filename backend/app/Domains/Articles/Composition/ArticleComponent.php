<?php

namespace App\Domains\Articles\Composition;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One part of a composed product (ADR 0174, Melding: TAK-0373): how much of the component goes into one piece, in the
 * base unit of the component. The database keeps the prices of the composed product in step (triggers of the migration).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $article_id the composed product
 * @property string $component_id
 * @property string $quantity
 * @property int $sort
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class ArticleComponent extends Model
{
    use BelongsToTenant, HasUuids;

    /** @var list<string> */
    protected $fillable = ['article_id', 'component_id', 'quantity', 'sort'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['sort' => 'integer', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }
}
