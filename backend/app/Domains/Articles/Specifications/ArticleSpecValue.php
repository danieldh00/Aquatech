<?php

namespace App\Domains\Articles\Specifications;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * The value(s) of one article for one attribute, already in their stored form (see SpecValueFormat).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $article_id
 * @property string $spec_attribute_id
 * @property list<string> $values
 */
final class ArticleSpecValue extends Model
{
    use BelongsToTenant, HasUuids;

    /** @var list<string> */
    protected $fillable = ['article_id', 'spec_attribute_id', 'values'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['values' => 'array'];
    }
}
