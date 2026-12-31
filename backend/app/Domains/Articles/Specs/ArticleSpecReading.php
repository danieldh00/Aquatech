<?php

namespace App\Domains\Articles\Specs;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleSupplier;
use App\Domains\Articles\Brand;
use App\Domains\Articles\Media\ArticleDocument;
use App\Domains\Articles\Media\ArticleImage;
use App\Domains\Articles\Media\ArticleMedia;
use App\Domains\Articles\Specifications\SpecValues;
use App\Domains\Planner\Recognition\AiDailyQuota;
use App\Domains\Purchasing\Documents\OrderDocumentFailed;
use App\Domains\Settings\AiModels;
use App\Domains\Settings\AiUsageRecorder;
use App\Domains\Settings\Settings;

/**
 * Reads values for the fields of the block "Specificaties" from the PDFs and photos of an article with the
 * organisation's own AI (Melding: TAK-0631): only the attributes of its category, per variant for an article group.
 * Checks that AI is on and set up and takes one request from the daily AI ceiling (given back when the service itself
 * failed). Nothing is stored: the screen shows the proposals and the user saves.
 *
 * @phpstan-import-type SpecFile from ArticleSpecReader
 * @phpstan-import-type SpecTarget from ArticleSpecReader
 * @phpstan-import-type Proposal from SpecProposals
 * @phpstan-import-type GridRow from SpecValues
 */
final class ArticleSpecReading
{
    /** All files together stay under the request limit of the AI service. */
    private const int MAX_BYTES = 20_000_000;

    public function __construct(
        private readonly Settings $settings,
        private readonly AiDailyQuota $quota,
        private readonly ArticleSpecReader $reader,
        private readonly AiUsageRecorder $usage,
        private readonly ArticleMedia $media,
        private readonly SpecValues $values,
    ) {}

    /**
     * @param  list<string>  $articleIds  the article itself, or variants of the article group
     * @param  list<string>  $attributeIds  attributes of its category
     * @return array{proposals: list<Proposal>, model: string} `article` and `attribute` of a proposal are ids
     *
     * @throws OrderDocumentFailed when there is nothing to read, AI is off or not set up, the ceiling is reached or reading failed
     */
    public function read(Article $article, array $articleIds, array $attributeIds): array
    {
        if ($article->group_id !== null) {
            throw new OrderDocumentFailed('sub_article', 'Een subartikel volgt zijn artikelgroep: haal de informatie op bij de artikelgroep.', 422);
        }
        $grid = $this->values->grid($article);
        $rows = array_values(array_filter($grid['rows'], static fn (array $row): bool => in_array($row['id'], $articleIds, true)));
        $attributes = array_values(array_filter($grid['attributes'], static fn (array $attribute): bool => in_array($attribute['id'], $attributeIds, true)));
        if ($rows === [] || $attributes === []) {
            throw new OrderDocumentFailed('nothing_asked', 'Er zijn geen kenmerken om op te zoeken. Vernieuw de pagina.', 422);
        }
        // Short keys instead of ids: fewer tokens, and the AI cannot mix them up.
        $articleOf = [];
        $targets = [];
        foreach ($this->targets($article, $rows) as $index => $text) {
            $articleOf['a'.($index + 1)] = $rows[$index]['id'];
            $targets[] = ['key' => 'a'.($index + 1), 'text' => $text];
        }
        $attributeOf = [];
        $questions = [];
        foreach ($attributes as $index => $attribute) {
            $key = 'k'.($index + 1);
            $attributeOf[$key] = $attribute['id'];
            $questions[] = ['key' => $key, 'name' => $attribute['name'], 'type' => $attribute['type'], 'unit' => $attribute['unit'], 'choices' => $attribute['choices'], 'multiple' => $attribute['multiple']];
        }
        $apiKey = $this->apiKey();
        $model = $this->settings->string('aiModel');
        $model = array_key_exists($model, AiModels::SELECTABLE) ? $model : AiModels::DEFAULT;
        $files = $this->files($article, $articleOf);
        if (! $this->quota->take()) {
            throw new OrderDocumentFailed('daily_limit', 'Het dagelijkse maximum voor AI-verzoeken is bereikt. Probeer het morgen opnieuw.', 429);
        }
        try {
            $read = $this->reader->read($apiKey, $model, $files, $questions, $targets);
        } catch (OrderDocumentFailed $error) {
            if (in_array($error->errorCode, ['auth', 'no_credit', 'rate_limited', 'api_error', 'unreachable'], true)) {
                $this->quota->release();
            }
            throw $error;
        }
        $this->usage->record('kenmerken_pdf', $read['model'], $read['usage'] ?? [], auth()->id() === null ? null : (string) auth()->id());
        $proposals = SpecProposals::from($read['answer'], $files, $questions, array_keys($articleOf));

        return [
            'proposals' => array_map(static fn (array $proposal): array => [...$proposal, 'article' => $articleOf[$proposal['article']], 'attribute' => $attributeOf[$proposal['attribute']]], $proposals),
            'model' => $read['model'],
        ];
    }

    private function apiKey(): string
    {
        if (! $this->settings->bool('aiEnabled')) {
            throw new OrderDocumentFailed('disabled', 'Lezen met AI staat uit (Beheer > Koppelingen > AI-sleutel).', 409);
        }
        $apiKey = $this->settings->string('anthropicApiKey');
        if ($apiKey === '') {
            throw new OrderDocumentFailed('not_configured', 'Lezen is niet ingesteld: een beheerder kan de API-sleutel invullen bij Beheer > Koppelingen > AI-sleutel.', 409);
        }

        return $apiKey;
    }

    /**
     * How the AI recognises each article in a data sheet of a series: codes, name, variant and the numbers of the suppliers.
     *
     * @param  list<GridRow>  $rows
     * @return list<string>
     */
    private function targets(Article $article, array $rows): array
    {
        $ids = array_column($rows, 'id');
        $brand = $article->main_group_id === null ? null : Brand::query()->whereKey($article->main_group_id)->value('name');
        $skus = [];
        foreach (ArticleSupplier::query()->select(['article_id', 'supplier_sku'])->whereIn('article_id', $ids)->where('supplier_sku', '!=', '')->get() as $link) {
            $skus[$link->article_id][] = (string) $link->supplier_sku;
        }
        $eans = Article::query()->whereIn('id', $ids)->pluck('ean', 'id')->all();

        return array_map(static fn (array $row): string => json_encode(array_filter([
            'artikelcode' => $row['code'], 'naam' => $row['name'], 'variant' => $row['label'], 'artikelgroep' => $row['id'] === $article->id ? '' : $article->name,
            'merk' => is_string($brand) ? $brand : '', 'nummers_leverancier' => array_values(array_unique($skus[$row['id']] ?? [])), 'ean' => is_string($eans[$row['id']] ?? null) ? $eans[$row['id']] : '',
        ]), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), $rows);
    }

    /**
     * The PDFs and pictures of the article and of the asked variants. The size is checked before anything is decrypted. The
     * shared files come first and so get the same keys in every request for a large group: the AI then reads them from its cache.
     *
     * @param  array<string, string>  $articleOf  key => article id
     * @return list<SpecFile>
     */
    private function files(Article $article, array $articleOf): array
    {
        $keyOf = array_flip($articleOf);
        $ids = array_values(array_unique([$article->id, ...array_values($articleOf)]));
        $documents = ArticleDocument::query()->whereIn('article_id', $ids)->orderBy('created_at')->orderBy('id')->get(ArticleDocument::DESCRIPTION);
        $images = ArticleImage::query()->whereIn('article_id', $ids)->orderBy('article_id')->get(ArticleImage::DESCRIPTION);
        if ($documents->isEmpty() && $images->isEmpty()) {
            throw new OrderDocumentFailed('no_documents', 'Dit artikel heeft geen PDF en geen foto. Voeg er eerst een toe bij "Afbeelding en PDF\'s".', 422);
        }
        $sizes = [...$documents->map(static fn (ArticleDocument $document): int => $document->size_bytes)->all(), ...$images->map(static fn (ArticleImage $image): int => $image->size_bytes)->all()];
        if (array_sum($sizes) > self::MAX_BYTES) {
            throw new OrderDocumentFailed('too_large', 'De PDF\'s en foto\'s van dit artikel zijn samen te groot om te lezen (hoogstens 20 MB). Verwijder een PDF.', 422);
        }
        $files = [];
        $owner = static fn (string $articleId): string => $articleId === $article->id ? '' : $keyOf[$articleId] ?? '';
        foreach ([true, false] as $shared) {
            foreach ($documents as $document) {
                if (($document->article_id === $article->id) === $shared) {
                    $files[] = ['key' => 'b'.(count($files) + 1), 'kind' => SpecProposals::PDF, 'name' => $document->name, 'article' => $owner($document->article_id),
                        'media_type' => 'application/pdf', 'base64' => base64_encode($this->media->documentBytes($document))];
                }
            }
            foreach ($images as $image) {
                $picture = ($image->article_id === $article->id) === $shared ? $this->media->imageOfArticle($image->article_id) : null;
                if ($picture !== null) {
                    $files[] = ['key' => 'b'.(count($files) + 1), 'kind' => SpecProposals::PHOTO, 'name' => $image->name, 'article' => $owner($image->article_id),
                        'media_type' => $picture['mime'], 'base64' => base64_encode($picture['bytes'])];
                }
            }
        }

        return $files;
    }
}
