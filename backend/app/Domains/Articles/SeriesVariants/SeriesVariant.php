<?php

namespace App\Domains\Articles\SeriesVariants;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A decision about a variant that a supplier PDF names (Melding: TAK-0639): not stocked (no article), or added and with a
 * temporary code until someone gives the article its own.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $group_id the main product
 * @property string $name as the PDF has it
 * @property string|null $article_id
 * @property string|null $temporary_code
 */
final class SeriesVariant extends Model
{
    use BelongsToTenant, HasUuids;

    /** How a temporary code starts: staff recognise it, and only such a code needs a look in the table. */
    public const string CODE_PREFIX = 'NIEUW-';

    public const int MAX_NAME = 120;

    protected $table = 'series_variants';

    /** @var list<string> */
    protected $fillable = ['group_id', 'name', 'article_id', 'temporary_code'];

    /**
     * Which of these articles still have the temporary code they were added with. They stay out of the webshop.
     *
     * @param  array<string, string>  $codes  article id => its code now
     * @return array<string, true> by article id
     */
    public static function withTemporaryCode(array $codes): array
    {
        $codes = array_filter($codes, static fn (string $code): bool => str_starts_with($code, self::CODE_PREFIX));
        if ($codes === []) {
            return [];
        }
        $found = [];
        foreach (self::query()->select(['article_id', 'temporary_code'])->whereIn('article_id', array_keys($codes))->get() as $variant) {
            if ($variant->article_id !== null && $variant->temporary_code === $codes[$variant->article_id]) {
                $found[$variant->article_id] = true;
            }
        }

        return $found;
    }
}
