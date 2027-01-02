<?php

namespace App\Domains\Articles\SeriesVariants;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleText;
use App\Domains\Articles\CodeRegistry;
use App\Domains\Articles\SubItems\NewSubItem;
use App\Domains\Articles\SubItems\SubItemLinks;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Adds a variant that a PDF names under its main product (Melding: TAK-0639), only after a click of an employee. It has no
 * price and a temporary code, and stays out of the webshop until it has an own code and a price and is switched on.
 */
final class NewSeriesVariant
{
    public function __construct(private readonly NewSubItem $items, private readonly SubItemLinks $links) {}

    /**
     * @param  string  $name  as the PDF has it
     * @param  string  $title  the name of the article
     *
     * @throws ValidationException when the main product has this variant or this option value already
     */
    public function add(Article $group, string $name, string $title, string $value, string $actorId): Article
    {
        return DB::transaction(function () use ($group, $name, $title, $value, $actorId): Article {
            // Two clicks at once: the second one waits here and then finds the variant.
            $locked = Article::query()->lockForUpdate()->findOrFail($group->id);
            $siblings = Article::query()->select(['id', 'sub_values'])->where('group_id', $locked->id)->orderBy('sub_sort')->get();
            // The value goes in the first option; what the others are is not guessed. An older group has its options only at the variants.
            $option = (string) ($locked->options[0]['name'] ?? array_key_first($siblings->first(static fn (Article $sibling): bool => $sibling->sub_values !== [])->sub_values ?? []) ?? SubItemLinks::DEFAULT_ATTRIBUTE);
            $added = SeriesVariant::query()->where('group_id', $locked->id)->whereIn('article_id', $siblings->modelKeys())->whereRaw('lower(name) = ?', [mb_strtolower($name)])->exists();
            if ($added) {
                throw ValidationException::withMessages(['name' => [ArticleText::get('series_added_already')]]);
            }
            if ($this->links->valueTaken($locked, $option, $value)) {
                throw ValidationException::withMessages(['value' => [ArticleText::get('sub_values_taken')]]);
            }
            // A value that the main product knows with other capitals keeps that spelling: twice the same value blocks saving it.
            $values = array_find($locked->options, static fn (array $row): bool => $row['name'] === $option)['values'] ?? [];
            $value = array_find($values, static fn (string $known): bool => mb_strtolower($known) === mb_strtolower($value)) ?? $value;
            $article = $this->items->create($locked, ['code' => self::freeCode($name), 'name' => $title, 'sub_values' => [$option => $value]], $this->links->optionsWith($locked, $option, $value), $actorId);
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
