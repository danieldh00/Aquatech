<?php

namespace App\Domains\Articles\Specifications;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * An attribute ("kenmerk") for technical specifications (Melding: TAK-0160): a number with a unit, a range with a unit, a choice list (one or
 * more values), yes/no or free text. One attribute can belong to several categories, so its values and filter are shared.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $name
 * @property string $type
 * @property string $unit
 * @property list<string> $choices
 * @property bool $multiple
 * @property string $customer_help Explanation behind the "?" in the webshop; empty = no "?" (Melding: TAK-0632)
 * @property string $search_hints Search terms and hints of the admin for the AI that finds values; never shown to customers (Melding: TAK-0642)
 */
final class SpecAttribute extends Model
{
    use BelongsToTenant, HasUuids;

    public const string NUMBER = 'getal';

    public const string CHOICE = 'keuzelijst';

    public const string YES_NO = 'janee';

    public const string TEXT = 'tekst';

    /** From one number to another, or a single number (Melding: TAK-0640). */
    public const string RANGE = 'bereik';

    public const array TYPES = [self::NUMBER, self::RANGE, self::CHOICE, self::YES_NO, self::TEXT];

    /** @var list<string> */
    protected $fillable = ['name', 'type', 'unit', 'choices', 'multiple', 'customer_help', 'search_hints'];

    /** @var array<string, string> */
    protected $attributes = ['customer_help' => '', 'search_hints' => ''];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['choices' => 'array', 'multiple' => 'boolean'];
    }
}
