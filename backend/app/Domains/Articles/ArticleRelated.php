<?php

namespace App\Domains\Articles;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A manual "Past bij" link from one article to another (module gerelateerde-artikelen).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $article_id
 * @property string $related_id
 * @property int $sort
 */
final class ArticleRelated extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'article_related';

    /** @var list<string> */
    protected $fillable = ['related_id', 'sort'];

    /**
     * @return BelongsTo<Article, $this>
     */
    public function related(): BelongsTo
    {
        return $this->belongsTo(Article::class, 'related_id');
    }
}
