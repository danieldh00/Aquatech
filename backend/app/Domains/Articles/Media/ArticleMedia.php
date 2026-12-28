<?php

namespace App\Domains\Articles\Media;

use App\Domains\Articles\Article;
use App\Support\Pdf\PdfRebuild;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

/**
 * Stores and reads the picture and the PDFs of an article (ADR 0041). The bytes are encrypted with the application
 * key before they go into the database.
 */
final class ArticleMedia
{
    /** At most this many PDFs per article. */
    public const int MAX_DOCUMENTS = 5;

    /** The small picture is at most this many pixels on the long side and this many bytes. */
    public const int THUMB_MAX_SIDE = 480;

    public const int THUMB_MAX_BYTES = 102_400;

    /** Behind the hash of the small picture. */
    public const string SMALL = '-klein';

    /** A PDF offered in the shop has at most this many pages (PdfRebuild refuses more). */
    public const int PUBLIC_MAX_PAGES = 200;

    /**
     * Picture and PDFs of an article, without bytes.
     *
     * @return array{image: array<string, mixed>|null, documents: list<array<string, mixed>>}
     */
    public function describe(Article $article): array
    {
        $image = ArticleImage::query()->where('article_id', $article->id)->select(ArticleImage::DESCRIPTION)->selectRaw('(thumb is not null) as has_thumb')->first();
        $documents = ArticleDocument::query()->where('article_id', $article->id)->orderBy('created_at')->get(ArticleDocument::DESCRIPTION);

        return [
            'image' => $image === null ? null : $this->imageData($image),
            'documents' => array_values($documents->map(fn (ArticleDocument $document): array => $this->documentData($document))->all()),
        ];
    }

    /**
     * Replaces the picture. Null when it was stored; otherwise the key of the reason in lang/nl/articles.php.
     */
    public function setImage(Article $article, string $bytes, string $fileName, ?string $thumbBytes = null): ?string
    {
        $clean = ImageCleaner::clean($bytes);
        if ($clean === null) {
            return 'image_invalid';
        }
        $values = [
            'name' => Str::limit(preg_replace('/[^\p{L}\p{N} ._()-]+/u', '', pathinfo(basename($fileName), PATHINFO_FILENAME)) ?: 'afbeelding', 150, ''),
            'mime' => $clean['mime'],
            'width' => $clean['width'],
            'height' => $clean['height'],
            'size_bytes' => strlen($clean['bytes']),
            'content_hash' => hash('sha256', $clean['bytes']),
            'data' => Crypt::encryptString($clean['bytes']),
        ];
        $image = ArticleImage::query()->where('article_id', $article->id)->first(['id', 'content_hash']);
        // A small picture is an extra: an invalid one is skipped. An old one stays only for the same picture.
        $thumb = $thumbBytes === null ? null : $this->cleanThumb($thumbBytes);
        if ($thumb !== null) {
            $values['thumb'] = Crypt::encryptString($thumb);
        } elseif ($image === null || $image->content_hash !== $values['content_hash']) {
            $values['thumb'] = null;
        }
        if ($image === null) {
            $image = new ArticleImage;
            $image->forceFill(['article_id' => $article->id, ...$values])->save();
        } else {
            $image->forceFill($values)->save();
        }

        return null;
    }

    /**
     * Stores the small picture of an existing picture (the browser made it). Null when stored; otherwise the key of
     * the reason in lang/nl/articles.php.
     */
    public function setThumb(Article $article, string $bytes): ?string
    {
        $thumb = $this->cleanThumb($bytes);
        $image = ArticleImage::query()->where('article_id', $article->id)->first(['id']);
        if ($thumb === null) {
            return 'thumb_invalid';
        }
        if ($image === null) {
            return 'image_missing';
        }
        $image->forceFill(['thumb' => Crypt::encryptString($thumb)])->save();

        return null;
    }

    /** A WebP or JPEG of at most 480 pixels and 100 kB without metadata, or null. */
    private function cleanThumb(string $bytes): ?string
    {
        $clean = ImageCleaner::clean($bytes, self::THUMB_MAX_BYTES, self::THUMB_MAX_SIDE);

        return $clean !== null && in_array($clean['mime'], ['image/webp', 'image/jpeg'], true) ? $clean['bytes'] : null;
    }

    /**
     * Up to `$limit` articles whose picture has no small picture yet (after the id `$after`), and how many in all.
     *
     * @return array{pending: int, ids: list<string>, next: string|null}
     */
    public function thumbsPending(string $after = '', int $limit = 25): array
    {
        $query = ArticleImage::query()->whereNull('thumb');
        $pending = (clone $query)->count();
        $rows = $query->when($after !== '', fn ($builder) => $builder->where('article_id', '>', $after))
            ->orderBy('article_id')->limit($limit + 1)->pluck('article_id')->map(fn (mixed $id): string => is_string($id) ? $id : '')->values()->all();
        $ids = array_slice($rows, 0, $limit);

        return ['pending' => $pending, 'ids' => $ids, 'next' => count($rows) > $limit && $ids !== [] ? $ids[count($ids) - 1] : null];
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

    /**
     * The decrypted picture with its type and hash, or null when the article has none.
     *
     * @return array{bytes: string, mime: string, hash: string}|null
     */
    public function image(Article $article): ?array
    {
        $image = ArticleImage::query()->where('article_id', $article->id)->first(['id', 'mime', 'content_hash', 'data']);

        return $image === null ? null : ['bytes' => Crypt::decryptString($image->data), 'mime' => $image->mime, 'hash' => $image->content_hash];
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
     * For the webshop catalogue (ADR 0060): per article the hash of its picture and its public PDFs, without bytes.
     * Two queries, whatever the number of articles.
     *
     * @param  list<string>  $articleIds
     * @return array<string, array{image: string|null, documents: list<array{id: string, name: string, size_bytes: int}>}>
     */
    public function shopMedia(array $articleIds): array
    {
        if ($articleIds === []) {
            return [];
        }
        $media = [];
        foreach (ArticleImage::query()->select(['article_id', 'content_hash'])->whereIn('article_id', $articleIds)->get() as $image) {
            $media[$image->article_id] = ['image' => $image->content_hash, 'documents' => []];
        }
        $documents = ArticleDocument::query()->select(['id', 'article_id', 'name', 'size_bytes'])
            ->whereIn('article_id', $articleIds)->where('public', true)->orderBy('created_at')->get();
        foreach ($documents as $document) {
            $media[$document->article_id] ??= ['image' => null, 'documents' => []];
            $media[$document->article_id]['documents'][] = ['id' => $document->id, 'name' => $document->name, 'size_bytes' => (int) $document->size_bytes];
        }

        return $media;
    }

    /**
     * The decrypted picture of an article by id, for the webshop; null when it has none. With `$small` the small
     * picture when there is one, otherwise the picture itself.
     *
     * @return array{bytes: string, mime: string, hash: string}|null
     */
    public function imageOfArticle(string $articleId, bool $small = false): ?array
    {
        $image = ArticleImage::query()->where('article_id', $articleId)->first(['id', 'mime', 'content_hash', 'data', 'thumb']);
        if ($image === null) {
            return null;
        }
        if ($small && is_string($image->thumb) && $image->thumb !== '') {
            $bytes = Crypt::decryptString($image->thumb);
            $info = @getimagesizefromstring($bytes);

            return ['bytes' => $bytes, 'mime' => $info === false ? 'image/webp' : $info['mime'], 'hash' => $image->content_hash.self::SMALL];
        }

        return ['bytes' => Crypt::decryptString($image->data), 'mime' => $image->mime, 'hash' => $image->content_hash];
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
