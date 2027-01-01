<?php

namespace App\Domains\Articles\SeriesVariants;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleText;
use App\Domains\Articles\CodeRegistry;
use App\Domains\Articles\Http\ArticleFields;
use App\Domains\Articles\SubItems\NewSubItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Adds a variant that a PDF names under its main product (Melding: TAK-0639), only after a click of an employee. It has no
 * price and a temporary code, and stays out of the webshop until it has an own code and a price and is switched on.
 */
final class NewSeriesVariant
{
    public function __construct(private readonly NewSubItem $items) {}

    /**
     * @throws ValidationException when the main product has this variant already
     */
    public function add(Article $group, string $name, string $actorId): Article
    {
        return DB::transaction(function () use ($group, $name, $actorId): Article {
            // Two clicks at once: the second one waits here and then finds the variant.
            $locked = Article::query()->lockForUpdate()->findOrFail($group->id);
            $siblings = Article::query()->select(['id', 'name', 'sub_values'])->where('group_id', $locked->id)->orderBy('sub_sort')->get();
            // The name goes in the first option; what the others are is not guessed. An older group has its options only at the variants.
            $option = $locked->options[0]['name'] ?? array_key_first($siblings->first(static fn (Article $sibling): bool => $sibling->sub_values !== [])->sub_values ?? []);
            // A value that the main product knows with other capitals keeps that spelling: twice the same value blocks saving it.
            $known = array_find($locked->options[0]['values'] ?? [], static fn (string $value): bool => mb_strtolower($value) === mb_strtolower($name));
            $values = $option === null ? [] : [$option => $known ?? $name];
            // "Bronpomp S4" with "S4 8/9" becomes "Bronpomp S4 8/9".
            $rest = array_udiff(explode(' ', $name), explode(' ', $locked->name), static fn (string $a, string $b): int => mb_strtolower($a) <=> mb_strtolower($b));
            $full = trim($locked->name.' '.($rest === [] ? $name : implode(' ', $rest)));
            foreach ($siblings as $sibling) {
                if (mb_strtolower($option === null ? $sibling->name : (string) ($sibling->sub_values[$option] ?? '')) === mb_strtolower($option === null ? $full : $name)) {
                    throw ValidationException::withMessages(['name' => [ArticleText::get('sub_values_taken')]]);
                }
            }
            $options = $locked->options;
            if (isset($options[0]) && $known === null) {
                $options[0]['values'][] = $name;
            }
            $article = $this->items->create($locked, ['code' => self::freeCode($name), 'name' => mb_substr($full, 0, ArticleFields::NAME_MAX), 'sub_values' => $values], $options, $actorId);
            SeriesVariant::query()->where('group_id', $locked->id)->whereNull('article_id')->whereRaw('lower(name) = ?', [mb_strtolower($name)])->delete();
            SeriesVariant::query()->create(['group_id' => $locked->id, 'name' => $name, 'article_id' => $article->id, 'temporary_code' => $article->code]);

            return $article;
        });
    }

    private static function freeCode(string $name): string
    {
        $part = trim(Str::upper((string) preg_replace('/[^A-Za-z0-9]+/', '-', Str::ascii($name))), '-');
        $base = rtrim(mb_substr(SeriesVariant::CODE_PREFIX.($part === '' ? 'VARIANT' : $part), 0, 35), '-');
        $code = $base;
        for ($suffix = 2; CodeRegistry::taken($code); $suffix++) {
            $code = $base.'-'.$suffix;
        }

        return $code;
    }
}
