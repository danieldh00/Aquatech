<?php

namespace App\Domains\Articles\Media;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A supplier PDF of an article (ADR 0041). `data` holds the encrypted bytes: load it only for a download.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $article_id
 * @property string $name
 * @property int $size_bytes
 * @property string $content_hash
 * @property bool $public
 * @property bool $publish_pending
 * @property string $public_problem
 * @property string $data
 */
final class ArticleDocument extends Model
{
    use BelongsToTenant, HasUuids;

    /** The columns that describe the document, without its bytes. */
    public const array DESCRIPTION = ['id', 'article_id', 'name', 'size_bytes', 'content_hash', 'public', 'publish_pending', 'public_problem', 'created_at'];

    /** @var list<string> */
    protected $fillable = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['public' => 'boolean', 'publish_pending' => 'boolean'];
    }
}
