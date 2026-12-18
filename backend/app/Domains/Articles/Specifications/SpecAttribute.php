<?php

namespace App\Domains\Articles\Specifications;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * An attribute ("kenmerk") for technical specifications (Melding: TAK-0160): a number with a unit, a choice list (one or
 * more values), yes/no or free text. One attribute can belong to several categories, so its values and filter are shared.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $name
 * @property string $type
 * @property string $unit
 * @property list<string> $choices
 * @property bool $multiple
 */
final class SpecAttribute extends Model
{
    use BelongsToTenant, HasUuids;

    public const string NUMBER = 'getal';

    public const string CHOICE = 'keuzelijst';

    public const string YES_NO = 'janee';

    public const string TEXT = 'tekst';

    public const array TYPES = [self::NUMBER, self::CHOICE, self::YES_NO, self::TEXT];

    /** @var list<string> */
    protected $fillable = ['name', 'type', 'unit', 'choices', 'multiple'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['choices' => 'array', 'multiple' => 'boolean'];
    }
}
