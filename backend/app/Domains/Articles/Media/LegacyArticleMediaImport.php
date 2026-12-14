<?php

namespace App\Domains\Articles\Media;

use App\Domains\Articles\Article;
use App\Domains\WorkOrders\LegacyWorkOrderImport;
use App\Support\Legacy\LegacySchema;
use App\Support\Legacy\LegacyValue;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Takes the pictures and PDFs of articles over from the old app (ADR 0146). The old app sealed them with its master key
 * (`vault.sealBytes`, context `<tenant>:artikel-afbeelding:<id>`, `…-klein:<id>` and `<tenant>:artikel-pdf:<id>`);
 * without that key everything waits (`*_waiting`) and the caller runs again. `*_unreadable` = could not be opened with the
 * key (wrong key: the caller runs again), `*_refused` = opened but refused by the checks of this app (final). An article that already has a picture
 * here keeps it, and a PDF with the same content is never added twice, so running it again is safe.
 */
final class LegacyArticleMediaImport
{
    public function __construct(private readonly ArticleMedia $media) {}

    /**
     * @return array<string, int>
     */
    public function run(LegacySchema $legacy, string $legacyTenantId, bool $dryRun = false, ?string $masterKey = null): array
    {
        $counts = [
            'images' => 0, 'images_existing' => 0, 'images_unreadable' => 0, 'images_refused' => 0, 'images_waiting' => 0,
            'documents' => 0, 'documents_existing' => 0, 'documents_unreadable' => 0, 'documents_refused' => 0, 'documents_waiting' => 0,
        ];
        $articles = [];
        foreach (Article::query()->pluck('id')->all() as $id) {
            if (is_string($id)) {
                $articles[$id] = true;
            }
        }
        DB::beginTransaction();
        try {
            if ($legacy->has('item_images') && $legacy->hasColumn('stock_items', 'image_id')) {
                $this->importImages($legacy, $legacyTenantId, $articles, $masterKey, $counts);
            }
            if ($legacy->has('item_documents')) {
                $this->importDocuments($legacy, $legacyTenantId, $articles, $masterKey, $counts);
            }
            $dryRun ? DB::rollBack() : DB::commit();
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }

        return $counts;
    }

    /**
     * One picture per article; the old app shared one picture between articles with the same photo, here every
     * article gets its own copy.
     *
     * @param  array<string, true>  $articles
     * @param  array<string, int>  $counts
     */
    private function importImages(LegacySchema $legacy, string $legacyTenantId, array $articles, ?string $masterKey, array &$counts): void
    {
        $withImage = [];
        foreach (ArticleImage::query()->pluck('article_id')->all() as $id) {
            if (is_string($id)) {
                $withImage[$id] = true;
            }
        }
        $links = $legacy->table('stock_items')->where('tenant_id', $legacyTenantId)->whereNotNull('image_id')->orderBy('id')->get(['id', 'image_id']);
        $byImage = [];
        foreach ($links as $link) {
            $articleId = LegacyValue::id($link->id);
            if (! isset($articles[$articleId])) {
                continue;
            }
            if (isset($withImage[$articleId])) {
                $counts['images_existing']++;

                continue;
            }
            $byImage[LegacyValue::id($link->image_id)][] = $articleId;
        }
        foreach (array_chunk(array_keys($byImage), 20) as $chunk) {
            $rows = $legacy->table('item_images')->where('tenant_id', $legacyTenantId)->whereIn('id', $chunk)->get(['id', 'name', 'data', 'thumb']);
            foreach ($rows as $old) {
                $imageId = LegacyValue::id($old->id);
                $targets = $byImage[$imageId] ?? [];
                if ($masterKey === null) {
                    $counts['images_waiting'] += count($targets);

                    continue;
                }
                $bytes = is_string($old->data) ? LegacyWorkOrderImport::openFile($old->data, $masterKey, $legacyTenantId.':artikel-afbeelding:'.$imageId) : null;
                $thumb = is_string($old->thumb) && $old->thumb !== '' ? LegacyWorkOrderImport::openFile($old->thumb, $masterKey, $legacyTenantId.':artikel-afbeelding-klein:'.$imageId) : null;
                if ($bytes === null) {
                    $counts['images_unreadable'] += count($targets);

                    continue;
                }
                foreach ($targets as $articleId) {
                    $article = Article::query()->find($articleId, ['id']);
                    if ($article === null || $this->media->setImage($article, $bytes, is_string($old->name) ? $old->name : 'afbeelding', $thumb) !== null) {
                        $counts['images_refused']++;

                        continue;
                    }
                    $counts['images']++;
                }
            }
        }
    }

    /**
     * The PDFs keep whether they show on the product page; the content check of this app runs again.
     *
     * @param  array<string, true>  $articles
     * @param  array<string, int>  $counts
     */
    private function importDocuments(LegacySchema $legacy, string $legacyTenantId, array $articles, ?string $masterKey, array &$counts): void
    {
        $ids = $legacy->table('item_documents')->where('tenant_id', $legacyTenantId)->orderBy('created_at')->orderBy('id')->pluck('id')->all();
        foreach (array_chunk($ids, 10) as $chunk) {
            $rows = $legacy->table('item_documents')->where('tenant_id', $legacyTenantId)->whereIn('id', $chunk)
                ->orderBy('created_at')->orderBy('id')->get(['id', 'item_id', 'name', 'content_hash', 'public', 'data']);
            foreach ($rows as $old) {
                $articleId = LegacyValue::id($old->item_id);
                if (! isset($articles[$articleId])) {
                    continue;
                }
                if (is_string($old->content_hash) && ArticleDocument::query()->where('article_id', $articleId)->where('content_hash', $old->content_hash)->exists()) {
                    $counts['documents_existing']++;

                    continue;
                }
                if ($masterKey === null) {
                    $counts['documents_waiting']++;

                    continue;
                }
                $id = LegacyValue::id($old->id);
                $bytes = is_string($old->data) ? LegacyWorkOrderImport::openFile($old->data, $masterKey, $legacyTenantId.':artikel-pdf:'.$id) : null;
                if ($bytes === null) {
                    $counts['documents_unreadable']++;

                    continue;
                }
                if (PdfCheck::problem($bytes) !== null) {
                    $counts['documents_refused']++;

                    continue;
                }
                $hash = hash('sha256', $bytes);
                $present = ArticleDocument::query()->where('article_id', $articleId);
                if ((clone $present)->where('content_hash', $hash)->exists()) {
                    $counts['documents_existing']++;

                    continue;
                }
                if ($present->count() >= ArticleMedia::MAX_DOCUMENTS) {
                    $counts['documents_refused']++;

                    continue;
                }
                $document = new ArticleDocument;
                $document->forceFill([
                    'article_id' => $articleId,
                    'name' => PdfCheck::safeName(is_string($old->name) ? $old->name : 'document.pdf'),
                    'size_bytes' => strlen($bytes),
                    'content_hash' => $hash,
                    'public' => (bool) $old->public,
                    'data' => Crypt::encryptString($bytes),
                ])->save();
                $counts['documents']++;
            }
        }
    }
}
