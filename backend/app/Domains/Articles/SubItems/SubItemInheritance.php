<?php

namespace App\Domains\Articles\SubItems;

use App\Domains\Articles\Article;
use App\Domains\Articles\Media\ArticleImage;
use App\Domains\Webshop\ShopArticleTerms;

/**
 * A sub-article takes over the webshop text of its article group (Melding: TAK-0159): the description and the shop fields
 * of the block "Producttekst" (brand, search-result description, search keywords). These are copies: changing one
 * afterwards never changes the other. The pictures are not copied: a sub-article without its own shows those of the group
 * (Melding: TAK-0634, ShopCatalogue).
 */
final class SubItemInheritance
{
    /** The shop text fields that are copied. */
    // Not the title for search engines: every sub-article would get the same page title (Melding: TAK-0462).
    private const array TERM_FIELDS = ['brand', 'seo_description', 'keywords'];

    /**
     * Gives a sub-article that leaves its group the pictures it showed until now, when it would show none otherwise: it
     * has none of its own and neither has its new group (null = it becomes a loose article). The bytes stay encrypted: a
     * copy is the same ciphertext under its own row.
     */
    public function keepImages(string $fromGroupId, ?string $toGroupId, Article $sub): void
    {
        if (ArticleImage::query()->whereIn('article_id', array_filter([$sub->id, $toGroupId]))->exists()) {
            return;
        }
        foreach (ArticleImage::inOrder()->where('article_id', $fromGroupId)->pluck('id') as $id) {
            $image = ArticleImage::query()->whereKey($id)->first();
            $image?->replicate(['id', 'article_id', 'created_at', 'updated_at'])->forceFill(['article_id' => $sub->id])->save();
        }
    }

    /**
     * Copies the texts of the group to the sub-article. With `$onlyEmpty` an own text of the sub-article is kept and only
     * what is missing is filled.
     */
    public function apply(Article $group, Article $sub, bool $onlyEmpty = false): void
    {
        if ((string) $group->description !== '' && (! $onlyEmpty || (string) $sub->description === '')) {
            $sub->forceFill(['description' => $group->description])->save();
        }
        $from = ShopArticleTerms::query()->where('article_id', $group->id)->first();
        if ($from === null) {
            return;
        }
        $terms = ShopArticleTerms::query()->where('article_id', $sub->id)->first();
        $created = $terms === null;
        $terms ??= new ShopArticleTerms;
        $values = [];
        foreach (self::TERM_FIELDS as $field) {
            $own = $terms->{$field};
            if ((string) $from->{$field} !== '' && (! $onlyEmpty || (string) $own === '')) {
                $values[$field] = $from->{$field};
            }
        }
        if ($values === [] && ! $created) {
            return;
        }
        if ($created) {
            // Publishing stays a separate choice: the new terms start unpublished, like a sub-article without terms.
            $values += ['article_id' => $sub->id];
        }
        $terms->forceFill($values)->save();
    }
}
