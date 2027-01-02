<?php

namespace App\Domains\Articles;

use App\Support\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * An own category of articles in at most five levels (table item_categories, five since TAK-0140 so the webshop tree
 * fits). An article chooses a category of level 2 or deeper; the levels above follow from it.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string|null $parent_id
 * @property int $level
 * @property string $name
 * @property int $sort
 * @property string|null $price_factor
 * @property int|null $install_minutes_hundredths installation time per unit for the articles below it (TAK-0362)
 * @property bool $pump_curve articles of this category and below have a pump curve (TAK-0637)
 * @property CarbonImmutable|null $archived_at
 */
final class Category extends Model
{
    use BelongsToTenant, HasUuids;

    public const int MAX_LEVEL = 5;

    /** The lowest level an article may be placed in. */
    public const int MIN_ARTICLE_LEVEL = 2;

    protected $table = 'item_categories';

    /** @var list<string> */
    protected $fillable = ['name', 'sort'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'level' => 'integer',
            'sort' => 'integer',
            'price_factor' => 'decimal:4',
            'install_minutes_hundredths' => 'integer',
            'pump_curve' => 'boolean',
            'archived_at' => 'immutable_datetime',
        ];
    }

    /**
     * Every category with its path ("Main > Second > Third"), also archived ones.
     *
     * @return array<string, array{path: string, level: int, archived: bool}> by id
     */
    public static function paths(): array
    {
        $all = [];
        foreach (self::query()->get(['id', 'parent_id', 'name', 'level', 'archived_at']) as $category) {
            $all[$category->id] = $category;
        }
        $paths = [];
        foreach ($all as $id => $category) {
            $names = [];
            for ($step = $category, $guard = 0; $step !== null && $guard < self::MAX_LEVEL; $step = $all[$step->parent_id ?? ''] ?? null, $guard++) {
                array_unshift($names, trim($step->name));
            }
            $paths[$id] = ['path' => implode(' > ', $names), 'level' => $category->level, 'archived' => $category->archived_at !== null];
        }

        return $paths;
    }
}
