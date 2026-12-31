<?php

namespace App\Domains\Articles\Specifications;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * An attribute in a category, with its order, whether it is required and the webshop filter settings (TAK-0162).
 * Subcategories inherit it; an own row of a subcategory for the same attribute overrides these settings there.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $category_id
 * @property string $spec_attribute_id
 * @property int $position
 * @property bool $required
 * @property bool $filter
 * @property int $filter_position
 * @property string $filter_mode
 * @property string|null $filter_step
 * @property list<string>|null $default_values The value of articles without an own one (TAK-0629), stored like ArticleSpecValue; null = none here.
 */
final class CategorySpecAttribute extends Model
{
    use BelongsToTenant, HasUuids;

    /** @var list<string> */
    protected $fillable = ['category_id', 'spec_attribute_id', 'position', 'required', 'filter', 'filter_position', 'filter_mode', 'filter_step', 'default_values'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['position' => 'integer', 'required' => 'boolean', 'filter' => 'boolean', 'filter_position' => 'integer', 'filter_step' => 'decimal:4', 'default_values' => 'array'];
    }
}
