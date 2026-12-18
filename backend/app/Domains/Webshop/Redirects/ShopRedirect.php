<?php

namespace App\Domains\Webshop\Redirects;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A permanent redirect of an old shop address to a new one (table shop_redirects): a merged main product or category.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $kind product, groep or categorie
 * @property string $from_slug
 * @property string $to_kind
 * @property string $to_slug
 */
final class ShopRedirect extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'shop_redirects';

    /** @var list<string> */
    protected $fillable = ['kind', 'from_slug', 'to_kind', 'to_slug'];
}
