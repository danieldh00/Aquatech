<?php

namespace App\Domains\Articles\Media;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * The picture of an article (ADR 0041). `data` holds the encrypted bytes: load it only when the picture itself is
 * served, never in a list.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $article_id
 * @property string $name
 * @property string $mime
 * @property int $width
 * @property int $height
 * @property int $size_bytes
 * @property string $content_hash
 * @property string $data
 */
final class ArticleImage extends Model
{
    use BelongsToTenant, HasUuids;

    /** The columns that describe the picture, without its bytes. */
    public const array DESCRIPTION = ['id', 'article_id', 'name', 'mime', 'width', 'height', 'size_bytes', 'content_hash', 'updated_at'];

    /** @var list<string> */
    protected $fillable = [];
}
