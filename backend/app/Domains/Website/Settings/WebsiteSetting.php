<?php

namespace App\Domains\Website\Settings;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One stored setting of the website. Only WebsiteSettings reads and writes it.
 *
 * @property string $name
 * @property string $value
 * @property bool $secret Encrypted with the key of this Hub, and never shown again
 */
#[Unguarded]
final class WebsiteSetting extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'site_settings';
}
