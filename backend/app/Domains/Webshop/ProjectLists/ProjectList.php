<?php

namespace App\Domains\Webshop\ProjectLists;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A project list of a business customer in the webshop (TAK-0044): a named saved cart with a note, for the customer only.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $customer_id
 * @property string $name
 * @property string|null $note
 * @property string $status
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class ProjectList extends Model
{
    use BelongsToTenant, HasUuids;

    public const string CONCEPT = 'concept';

    public const string QUOTE_REQUESTED = 'offerte_aangevraagd';

    protected $table = 'shop_project_lists';

    /** @var list<string> */
    protected $fillable = ['customer_id', 'name', 'note', 'status'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }

    /**
     * @return HasMany<ProjectListLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(ProjectListLine::class)->orderBy('position');
    }
}
