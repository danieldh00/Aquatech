<?php

namespace App\Domains\Articles\SubItems;

use App\Domains\Articles\Article;
use App\Domains\Articles\Media\ArticleImage;
use App\Domains\Webshop\ShopArticleTerms;

/**
 * A sub-article takes over the picture and the webshop text of its article group (Melding: TAK-0159). These are
 * copies: changing one afterwards never changes the other. The text is the description and the shop fields of the
 * block "Producttekst" (brand, search-result title and description, search keywords).
 */
final class SubItemInheritance
{
    /** The shop text fields that are copied. */
    // Not the title for search engines: every sub-article would get the same page title (Melding: TAK-0462).
    private const array TERM_FIELDS = ['brand', 'seo_description', 'keywords'];

    /**
     * Copies the picture (with its small version) and the texts of the group to the sub-article. With `$onlyEmpty` an
     * own picture or text of the sub-article is kept and only what is missing is filled.
     */
    public function apply(Article $group, Article $sub, bool $onlyEmpty = false): void
    {
        $this->copyImage($group, $sub, $onlyEmpty);
        $this->copyTexts($group, $sub, $onlyEmpty);
    }

    private function copyImage(Article $group, Article $sub, bool $onlyEmpty): void
    {
        if ($onlyEmpty && ArticleImage::query()->where('article_id', $sub->id)->exists()) {
            return;
        }
        $image = ArticleImage::query()->where('article_id', $group->id)->first();
        if ($image === null) {
            return;
        }
        ArticleImage::query()->where('article_id', $sub->id)->delete();
        // The bytes stay encrypted: the copy is the same ciphertext under its own row.
        $copy = $image->replicate(['id', 'article_id', 'created_at', 'updated_at']);
        $copy->forceFill(['article_id' => $sub->id])->save();
    }

    private function copyTexts(Article $group, Article $sub, bool $onlyEmpty): void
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
