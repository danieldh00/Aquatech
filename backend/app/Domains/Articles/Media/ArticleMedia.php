<?php

namespace App\Domains\Articles\Media;

use App\Domains\Articles\Article;
use App\Support\Pdf\PdfRebuild;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Stores and reads the pictures and the PDFs of an article (ADR 0041). The bytes are encrypted with the application
 * key before they go into the database.
 */
final class ArticleMedia
{
    /** At most this many pictures per article. */
    public const int MAX_IMAGES = 20;

    /** At most this many PDFs per article. */
    public const int MAX_DOCUMENTS = 5;

    /** A PDF offered in the shop has at most this many pages (PdfRebuild refuses more). */
    public const int PUBLIC_MAX_PAGES = 200;

    /**
     * Pictures (the main one first) and PDFs of an article, without bytes. `inherited` has the pictures of the main
     * product when a variant has none of its own: the shop shows those (Melding: TAK-0634).
     *
     * @return array{images: list<array<string, mixed>>, inherited: array{article_id: string, images: list<array<string, mixed>>}|null, documents: list<array<string, mixed>>}
     */
    public function describe(Article $article): array
    {
        $images = $this->imagesOf($article->id);
        $fromGroup = $images === [] && $article->group_id !== null ? $this->imagesOf($article->group_id) : [];
        $documents = ArticleDocument::query()->where('article_id', $article->id)->orderBy('created_at')->get(ArticleDocument::DESCRIPTION);

        return [
            'images' => $images,
            'inherited' => $fromGroup === [] ? null : ['article_id' => (string) $article->group_id, 'images' => $fromGroup],
            'documents' => array_values($documents->map(fn (ArticleDocument $document): array => $this->documentData($document))->all()),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function imagesOf(string $articleId): array
    {
        $images = ArticleImage::inOrder()->where('article_id', $articleId)->select(ArticleImage::DESCRIPTION)->selectRaw('(thumb is not null) as has_thumb')->get();

        return array_values($images->map(fn (ArticleImage $image): array => $this->imageData($image))->all());
    }

    /**
     * Adds a picture behind the ones that are there, or in front of them as the main picture. Nothing is ever replaced.
     * Null when it was stored; otherwise the key of the reason in lang/nl/articles.php.
     *
     * @param  array<string, string>  $sizes  The smaller versions the browser made, by the value of PictureSize.
     */
    public function addImage(Article $article, string $bytes, string $fileName, array $sizes = [], bool $main = false): ?string
    {
        $clean = ImageCleaner::clean($bytes);
        if ($clean === null) {
            return 'image_invalid';
        }
        $hash = hash('sha256', $clean['bytes']);
        $values = [
            'article_id' => $article->id,
            'name' => Str::limit(preg_replace('/[^\p{L}\p{N} ._()-]+/u', '', pathinfo(basename($fileName), PATHINFO_FILENAME)) ?: 'afbeelding', 150, ''),
            'mime' => $clean['mime'],
            'width' => $clean['width'],
            'height' => $clean['height'],
            'size_bytes' => strlen($clean['bytes']),
            'content_hash' => $hash,
            'data' => Crypt::encryptString($clean['bytes']),
        ];
        // A smaller version is an extra: an invalid one is skipped.
        foreach (PictureSize::cases() as $size) {
            $sized = isset($sizes[$size->value]) ? $this->cleanSized($sizes[$size->value], $size) : null;
            if ($sized !== null) {
                $values[$size->value] = Crypt::encryptString($sized);
            }
        }

        return DB::transaction(function () use ($article, $hash, $values, $main): ?string {
            $images = $this->lockedImages($article);
            $same = $images->firstWhere('content_hash', $hash);
            if ($same !== null) {
                if (! $main) {
                    return 'image_double';
                }
                $this->placeFirst($images, [$same->id]);

                return null;
            }
            if ($images->count() >= self::MAX_IMAGES) {
                return 'image_limit';
            }
            $position = $main ? $images->min('position') : $images->max('position');
            $image = new ArticleImage;
            $image->forceFill([...$values, 'position' => is_int($position) ? $position + ($main ? -1 : 1) : 0])->save();

            return null;
        });
    }

    /**
     * Puts the named pictures in front, in the order given; the others follow in the order they had. The first one is the
     * main picture. False when one of them is not a picture of this article.
     *
     * @param  list<string>  $ids
     */
    public function orderImages(Article $article, array $ids): bool
    {
        return DB::transaction(function () use ($article, $ids): bool {
            $images = $this->lockedImages($article);
            if (array_diff($ids, $images->modelKeys()) !== []) {
                return false;
            }
            $this->placeFirst($images, $ids);

            return true;
        });
    }

    /**
     * The pictures of the article in order. The lock on the article makes two people who add or move pictures at the same
     * moment wait for each other.
     *
     * @return Collection<int, ArticleImage>
     */
    private function lockedImages(Article $article): Collection
    {
        Article::query()->whereKey($article->id)->lockForUpdate()->value('id');

        return ArticleImage::inOrder()->where('article_id', $article->id)->get(['id', 'content_hash', 'position']);
    }

    /**
     * @param  Collection<int, ArticleImage>  $images
     * @param  list<string>  $ids
     */
    private function placeFirst(Collection $images, array $ids): void
    {
        foreach (array_values(array_unique([...$ids, ...$images->modelKeys()])) as $position => $id) {
            ArticleImage::query()->whereKey($id)->update(['position' => $position]);
        }
    }

    /**
     * Stores smaller versions of an existing picture (the browser made them), all or none. Null when stored; otherwise
     * the key of the reason in lang/nl/articles.php.
     *
     * @param  array<string, string>  $sizes  The bytes by the value of PictureSize.
     * @param  string|null  $madeFrom  Hash of the picture they were made from: refused when it was removed meanwhile. Without
     *                                 it they belong to the main picture.
     */
    public function setSizes(Article $article, array $sizes, ?string $madeFrom = null): ?string
    {
        $values = [];
        foreach (PictureSize::cases() as $size) {
            if (! isset($sizes[$size->value])) {
                continue;
            }
            $sized = $this->cleanSized($sizes[$size->value], $size);
            if ($sized === null) {
                return $size->value.'_invalid';
            }
            $values[$size->value] = Crypt::encryptString($sized);
        }
        if ($values === []) {
            return 'thumb_invalid';
        }
        $main = ArticleImage::inOrder()->where('article_id', $article->id)->value('content_hash');
        if (! is_string($main)) {
            return 'image_missing';
        }
        // One statement on the hash, so another picture never gets these sizes.
        $stored = ArticleImage::query()->where('article_id', $article->id)->where('content_hash', $madeFrom ?? $main)->update($values);

        return $stored > 0 ? null : 'image_replaced';
    }

    /** A WebP or JPEG within the limits of the size, without metadata, or null. */
    private function cleanSized(string $bytes, PictureSize $size): ?string
    {
        $clean = ImageCleaner::clean($bytes, $size->maxBytes(), $size->maxSide());

        return $clean !== null && in_array($clean['mime'], ['image/webp', 'image/jpeg'], true) ? $clean['bytes'] : null;
    }

    /**
     * Up to `$limit` pictures that miss a smaller version (after the picture `$after`), and how many in all.
     *
     * @return array{pending: int, images: list<array{article_id: string, hash: string}>, next: string|null}
     */
    public function thumbsPending(string $after = '', int $limit = 25): array
    {
        $query = ArticleImage::query()->where(fn ($builder) => $builder->whereNull('thumb')->orWhereNull('medium'));
        $pending = (clone $query)->count();
        $rows = $query->when($after !== '', fn ($builder) => $builder->where('id', '>', $after))->orderBy('id')->limit($limit + 1)->get(['id', 'article_id', 'content_hash']);
        $part = $rows->take($limit);

        return [
            'pending' => $pending,
            'images' => array_values($part->map(static fn (ArticleImage $image): array => ['article_id' => $image->article_id, 'hash' => $image->content_hash])->all()),
            'next' => $rows->count() > $limit ? $part->last()?->id : null,
        ];
    }

    /**
     * Adds a PDF. Null when it was stored; otherwise the key of the reason in lang/nl/articles.php.
     */
    public function addDocument(Article $article, string $bytes, string $fileName): ?string
    {
        $problem = PdfCheck::problem($bytes);
        if ($problem !== null) {
            return $problem;
        }
        if (ArticleDocument::query()->where('article_id', $article->id)->count() >= self::MAX_DOCUMENTS) {
            return 'pdf_limit';
        }
        $hash = hash('sha256', $bytes);
        if (ArticleDocument::query()->where('article_id', $article->id)->where('content_hash', $hash)->exists()) {
            return 'pdf_double';
        }
        $document = new ArticleDocument;
        $document->forceFill([
            'article_id' => $article->id,
            'name' => PdfCheck::safeName($fileName),
            'size_bytes' => strlen($bytes),
            'content_hash' => $hash,
            'public' => false,
            'data' => Crypt::encryptString($bytes),
        ])->save();

        return null;
    }

    /**
     * Makes a PDF public or private. Before a PDF goes public it is rebuilt from its pages only (PdfRebuild, the same
     * as a packing slip): links, actions, forms, attachments and metadata stay behind, so what the shop offers can
     * carry nothing active even when the upload screen (PdfCheck) missed something. The rebuilt file replaces the
     * stored one. Null when done; otherwise the Dutch reason the PDF cannot be offered.
     */
    public function setPublic(ArticleDocument $document, bool $public): ?string
    {
        if (! $public || $document->public) {
            ArticleDocument::query()->whereKey($document->id)->update(['public' => $public]);

            return null;
        }
        $checked = PdfRebuild::check($this->documentBytes($document), PdfCheck::MAX_BYTES, self::PUBLIC_MAX_PAGES, 'De PDF');
        if (! isset($checked['bytes'])) {
            return $checked['error'] ?? PdfRebuild::UNUSABLE;
        }
        $hash = hash('sha256', $checked['bytes']);
        if (ArticleDocument::query()->where('article_id', $document->article_id)->where('content_hash', $hash)->whereKeyNot($document->id)->exists()) {
            return __('articles.pdf_double');
        }
        ArticleDocument::query()->whereKey($document->id)->update([
            'public' => true,
            'size_bytes' => strlen($checked['bytes']),
            'content_hash' => $hash,
            'data' => Crypt::encryptString($checked['bytes']),
        ]);

        return null;
    }

    /** One PDF of the article without its bytes, or null. */
    public function document(Article $article, string $id): ?ArticleDocument
    {
        return ArticleDocument::query()->where('article_id', $article->id)->whereKey($id)->first(ArticleDocument::DESCRIPTION);
    }

    /** The decrypted bytes of a PDF found with `document()`. */
    public function documentBytes(ArticleDocument $document): string
    {
        $data = ArticleDocument::query()->whereKey($document->id)->value('data');

        return is_string($data) ? Crypt::decryptString($data) : '';
    }

    /**
     * For the webshop catalogue (ADR 0060): per article the hashes of its pictures (the main one first) and its public
     * PDFs, without bytes. Two queries, whatever the number of articles.
     *
     * @param  list<string>  $articleIds
     * @return array<string, array{images: list<string>, documents: list<array{id: string, name: string, size_bytes: int}>}>
     */
    public function shopMedia(array $articleIds): array
    {
        if ($articleIds === []) {
            return [];
        }
        $media = [];
        foreach (ArticleImage::inOrder()->select(['article_id', 'content_hash'])->whereIn('article_id', $articleIds)->get() as $image) {
            $media[$image->article_id] ??= ['images' => [], 'documents' => []];
            $media[$image->article_id]['images'][] = $image->content_hash;
        }
        $documents = ArticleDocument::query()->select(['id', 'article_id', 'name', 'size_bytes'])
            ->whereIn('article_id', $articleIds)->where('public', true)->orderBy('created_at')->get();
        foreach ($documents as $document) {
            $media[$document->article_id] ??= ['images' => [], 'documents' => []];
            $media[$document->article_id]['documents'][] = ['id' => $document->id, 'name' => $document->name, 'size_bytes' => (int) $document->size_bytes];
        }

        return $media;
    }

    /**
     * A decrypted picture of an article: the main one, or the one whose hash starts with `$hash` (checked hexadecimal text); null when there is none.
     * With `$size` that version when there is one, otherwise the picture itself. The bytes of the other versions stay in
     * the database.
     *
     * @return array{bytes: string, mime: string, hash: string}|null
     */
    public function imageOfArticle(string $articleId, ?PictureSize $size = null, string $hash = ''): ?array
    {
        $found = ArticleImage::inOrder()->where('article_id', $articleId)->when($hash !== '', fn ($builder) => $builder->where('content_hash', 'like', $hash.'%'))
            ->first(['id', 'mime', 'content_hash']);
        if ($found === null) {
            return null;
        }
        $sized = $size === null ? null : ArticleImage::query()->whereKey($found->id)->value($size->value);
        if ($size !== null && is_string($sized) && $sized !== '') {
            $bytes = Crypt::decryptString($sized);
            $info = @getimagesizefromstring($bytes);

            return ['bytes' => $bytes, 'mime' => $info === false ? 'image/webp' : $info['mime'], 'hash' => $found->content_hash.$size->hashSuffix()];
        }
        $data = ArticleImage::query()->whereKey($found->id)->value('data');

        // Removed between the two queries.
        return is_string($data) ? ['bytes' => Crypt::decryptString($data), 'mime' => $found->mime, 'hash' => $found->content_hash] : null;
    }

    /**
     * A public PDF of an article with its bytes, for the product page of the webshop; null when unknown or not public.
     *
     * @return array{name: string, bytes: string}|null
     */
    public function publicDocument(string $articleId, string $documentId): ?array
    {
        $document = ArticleDocument::query()->where('article_id', $articleId)->where('public', true)->whereKey($documentId)->first(['id', 'name']);

        return $document === null ? null : ['name' => $document->name, 'bytes' => $this->documentBytes($document)];
    }

    /**
     * @return array<string, mixed>
     */
    public function imageData(ArticleImage $image): array
    {
        return [
            'id' => $image->id,
            'name' => $image->name,
            'mime' => $image->mime,
            'width' => $image->width,
            'height' => $image->height,
            'size_bytes' => $image->size_bytes,
            'hash' => $image->content_hash,
            'has_thumb' => (bool) $image->getAttribute('has_thumb'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function documentData(ArticleDocument $document): array
    {
        return [
            'id' => $document->id,
            'name' => $document->name,
            'size_bytes' => $document->size_bytes,
            'public' => $document->public,
        ];
    }
}
