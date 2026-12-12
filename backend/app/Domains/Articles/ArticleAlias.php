<?php

namespace App\Domains\Articles;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * An old number or other search name of an article; unique in the organisation and never equal to an article code.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $article_id
 * @property string $alias
 * @property string $kind
 */
final class ArticleAlias extends Model
{
    use BelongsToTenant, HasUuids;

    /** @var list<string> */
    protected $fillable = ['alias', 'kind'];
}
