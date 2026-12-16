<?php

namespace App\Domains\Articles;

use App\Models\User;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An old number or other search name of an article; unique in the organisation and never equal to an article code.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $article_id
 * @property string $alias
 * @property string $kind
 * @property string|null $created_by
 * @property Carbon|null $created_at
 */
final class ArticleAlias extends Model
{
    use BelongsToTenant, HasUuids;

    /** @var list<string> */
    protected $fillable = ['alias', 'kind'];

    /**
     * The user who made this old number (a code change), if known.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
