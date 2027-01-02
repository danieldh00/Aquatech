<?php

namespace App\Domains\Website\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * An image that was uploaded for the website. Public, so not encrypted. Never read `data` in a list.
 *
 * @property string $id
 * @property string $path As the image columns and /storage/ have it: images/<name>
 * @property string $mime
 * @property int $size_bytes
 * @property string $content_hash
 * @property string $data Base64
 */
#[Unguarded]
final class SiteFile extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'site_files';
}
