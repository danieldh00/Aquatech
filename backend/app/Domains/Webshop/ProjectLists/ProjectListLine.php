<?php

namespace App\Domains\Webshop\ProjectLists;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One line of a project list: an article code (or CODE@PACK) and a quantity. No price is kept.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $project_list_id
 * @property int $position
 * @property string $code
 * @property int $qty
 */
final class ProjectListLine extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'shop_project_list_lines';

    /** @var list<string> */
    protected $fillable = ['project_list_id', 'position', 'code', 'qty'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['position' => 'integer', 'qty' => 'integer'];
    }
}
