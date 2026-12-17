<?php

namespace App\Domains\Archive\Http;

use App\Domains\Archive\ArchiveKind;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** What the archive screen moves to the archive: the kinds, records last changed before a day (Amsterdam) and a search text. */
final class ArchiveFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'kinds' => ['required', 'array', 'min:1'],
            'kinds.*' => ['string', Rule::in(ArchiveKind::KINDS)],
            'before' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
        ];
    }

    /**
     * @return list<string>
     */
    public function kinds(): array
    {
        return array_values(array_unique(array_map(static fn (mixed $kind): string => is_string($kind) ? $kind : '', $this->array('kinds'))));
    }

    /**
     * Applies the date and the search text to a query of one kind.
     *
     * @param  Builder<covariant Model>  $query
     * @return Builder<covariant Model>
     */
    public function narrow(Builder $query, string $kind): Builder
    {
        if ($this->filled('before')) {
            $query->where('updated_at', '<', CarbonImmutable::parse($this->string('before')->toString(), 'Europe/Amsterdam')->startOfDay()->utc());
        }

        return self::search($query, $kind, $this->string('q')->toString());
    }

    /**
     * Keeps the rows where one of the search columns contains the text (wildcards in the text are escaped).
     *
     * @param  Builder<covariant Model>  $query
     * @return Builder<covariant Model>
     */
    public static function search(Builder $query, string $kind, string $text): Builder
    {
        $text = trim($text);
        if ($text === '') {
            return $query;
        }
        $like = '%'.addcslashes($text, '\\%_').'%';

        return $query->where(static function (Builder $inner) use ($kind, $like): void {
            foreach (ArchiveKind::searchColumns($kind) as $column) {
                $inner->orWhere($column, 'ilike', $like);
            }
        });
    }
}
