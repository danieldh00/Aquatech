<?php

namespace App\Domains\Website\Admin\Kinds;

use App\Domains\Website\Pages\DatabasePages;
use Closure;
use Illuminate\Database\Eloquent\Model;

/** For items with an address of their own. */
trait HasSlug
{
    /** @return array<string, list<Closure>> */
    public function rules(?Model $item): array
    {
        return ['slug' => [function (string $attribute, mixed $value, Closure $fail) use ($item): void {
            if (is_string($value) && $this->slugTaken($value, $item)) {
                $fail('Deze URL is al in gebruik.');
            }
        }]];
    }

    /** Whether another item on the website has this address. */
    public function slugTaken(string $slug, ?Model $item): bool
    {
        // The website ignores capitals and accents in an address, so they do not make it another one.
        $wanted = DatabasePages::plain($slug);

        return $this->query()->pluck('slug', 'id')
            ->contains(static fn (mixed $known, mixed $id): bool => $id !== $item?->getKey() && is_string($known) && DatabasePages::plain($known) === $wanted);
    }
}
