<?php

namespace App\Domains\Articles\Specs;

use App\Domains\Articles\Article;
use Illuminate\Support\Facades\DB;

/**
 * The specifications that the AI found wait as drafts (articles.specifications_draft, with source and quote) until an
 * admin accepts them (Melding: TAK-0311, S-04). The shop and every other reader only know `specifications`, so a draft
 * never reaches a customer. Own specifications and drafts share the names: a name is only there once.
 */
final class SpecDrafts
{
    /**
     * Own specifications and drafts together, for the name check of SpecValidator.
     *
     * @return list<array{name: string, value: string}>
     */
    public static function taken(Article $article): array
    {
        return [...$article->specifications, ...array_map(static fn (array $draft): array => ['name' => $draft['name'], 'value' => $draft['value']], $article->specifications_draft)];
    }

    /**
     * Adds new drafts to a locked article.
     *
     * @param  list<array{name: string, value: string, source: string, quote: string}>  $rows
     */
    public static function store(Article $locked, array $rows): void
    {
        $locked->forceFill(['specifications_draft' => [...$locked->specifications_draft, ...$rows]])->save();
    }

    /**
     * Accepts (moves to the specifications) or rejects (drops) drafts: the named ones, or all when no names are given.
     * An accepted name that the article got meanwhile is dropped; a draft that does not fit in the full list stays.
     *
     * @param  list<string>  $names
     * @return array{accepted: int, rejected: int}
     */
    public static function decide(Article $article, bool $accept, array $names): array
    {
        $result = ['accepted' => 0, 'rejected' => 0];
        DB::transaction(function () use ($article, $accept, $names, &$result): void {
            $locked = Article::query()->lockForUpdate()->findOrFail($article->id);
            $wanted = array_map(mb_strtolower(...), $names);
            $own = $locked->specifications;
            $taken = array_map(static fn (array $row): string => mb_strtolower($row['name']), $own);
            $keep = [];
            foreach ($locked->specifications_draft as $draft) {
                if ($wanted !== [] && ! in_array(mb_strtolower($draft['name']), $wanted, true)) {
                    $keep[] = $draft;

                    continue;
                }
                if ($accept && count($own) >= SpecValidator::MAX_SPECS) {
                    // No room: the draft stays, so the admin can remove an own specification and accept again.
                    $keep[] = $draft;
                } elseif ($accept && ! in_array(mb_strtolower($draft['name']), $taken, true)) {
                    $own[] = ['name' => $draft['name'], 'value' => $draft['value']];
                    $taken[] = mb_strtolower($draft['name']);
                    $result['accepted']++;
                } else {
                    $result['rejected']++;
                }
            }
            $locked->forceFill(['specifications' => $own, 'specifications_draft' => $keep])->save();
            $article->setRawAttributes($locked->getAttributes(), true);
        });

        return $result;
    }
}
