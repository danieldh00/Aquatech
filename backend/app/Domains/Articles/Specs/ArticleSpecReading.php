<?php

namespace App\Domains\Articles\Specs;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleSupplier;
use App\Domains\Articles\Brand;
use App\Domains\Articles\Media\ArticleDocument;
use App\Domains\Articles\Media\ArticleImage;
use App\Domains\Articles\Media\ArticleMedia;
use App\Domains\Articles\PumpCurves\PumpCurveProposals;
use App\Domains\Articles\PumpCurves\PumpCurveReader;
use App\Domains\Articles\PumpCurves\PumpCurves;
use App\Domains\Articles\SeriesVariants\MissingVariants;
use App\Domains\Articles\SeriesVariants\PdfNumbers;
use App\Domains\Articles\SeriesVariants\SeriesVariant;
use App\Domains\Articles\SeriesVariants\SeriesVariantReader;
use App\Domains\Articles\Specifications\ArticleSpecValue;
use App\Domains\Articles\Specifications\SpecAttribute;
use App\Domains\Articles\Specifications\SpecSchema;
use App\Domains\Articles\Specifications\SpecValues;
use App\Domains\Planner\Recognition\AiDailyQuota;
use App\Domains\Purchasing\Documents\OrderDocumentFailed;
use App\Domains\Settings\AiModels;
use App\Domains\Settings\AiUsageRecorder;
use App\Domains\Settings\Settings;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

/**
 * Finds values for the fields of the block "Specificaties" with the organisation's own AI, in the PDFs and photos of the
 * article (`read`) or on the internet (`lookUp`) (Melding: TAK-0631): only the attributes of its category, per variant for an article group.
 * `readCurves` does the same for the block "Pompcurve" (Melding: TAK-0637), `missingVariants` names the variants of the series that the article group does not have (Melding: TAK-0639).
 * Checks that AI is on and set up and takes one request from the daily AI ceiling (given back when the service itself
 * failed). Nothing is stored: the screen shows the proposals and the user saves.
 *
 * @phpstan-import-type SpecFile from ArticleSpecReader
 * @phpstan-import-type SpecQuestion from ArticleSpecReader
 * @phpstan-import-type SpecTarget from ArticleSpecReader
 * @phpstan-import-type Proposal from SpecProposals
 * @phpstan-import-type Grid from SpecValues
 * @phpstan-import-type SchemaRow from SpecSchema
 * @phpstan-import-type CurveProposal from PumpCurveProposals
 * @phpstan-import-type Missing from MissingVariants
 * @phpstan-import-type PdfNumber from PdfNumbers
 * @phpstan-import-type Text from SpecDutch
 * @phpstan-import-type Change from SpecDutch
 */
final class ArticleSpecReading
{
    /** All files together stay under the request limit of the AI service. */
    private const int MAX_BYTES = 20_000_000;

    /** At most this many pictures of the article itself: more cost tokens and seldom show another value. */
    private const int MAX_PICTURES = 5;

    /** Spellings in use that go along with a text attribute, and how long one may be. */
    private const int MAX_KNOWN = 15;

    private const int MAX_KNOWN_LENGTH = 60;

    public function __construct(
        private readonly Settings $settings,
        private readonly AiDailyQuota $quota,
        private readonly ArticleSpecReader $reader,
        private readonly ArticleSpecSearcher $searcher,
        private readonly AiUsageRecorder $usage,
        private readonly ArticleMedia $media,
        private readonly SpecValues $values,
        private readonly PumpCurveReader $curveReader,
        private readonly PumpCurves $curves,
        private readonly SeriesVariantReader $variantReader,
        private readonly SpecTranslator $translator,
    ) {}

    /**
     * Reads the PDFs and photos.
     *
     * @param  list<string>  $articleIds  the article itself, or variants of the article group
     * @param  list<string>  $attributeIds  attributes of its category
     * @param  array<string, list<string>>  $known  attribute id => spellings of the values on the screen that are not saved yet
     * @param  array<string, array<string, string>>  $filled  article id => attribute id => value on the screen: tells which row of a table belongs to the article
     * @return array{proposals: list<Proposal>, model: string} `article` and `attribute` of a proposal are ids
     *
     * @throws OrderDocumentFailed when there is nothing to read, AI is off or not set up, the ceiling is reached or reading failed
     */
    public function read(Article $article, array $articleIds, array $attributeIds, array $known = [], array $filled = []): array
    {
        [$articleOf, $targets, $attributeOf, $questions] = $this->question($article, $articleIds, $attributeIds, $known, $filled);
        $apiKey = $this->apiKey('Lezen');
        $model = $this->settings->string('aiModel');
        $model = array_key_exists($model, AiModels::SELECTABLE) ? $model : AiModels::DEFAULT;
        $files = $this->files($article, $articleOf);
        $read = $this->ask(fn (): array => $this->reader->read($apiKey, $model, $files, $questions, $targets));
        $this->usage->record('kenmerken_pdf', $read['model'], $read['usage'] ?? [], auth()->id() === null ? null : (string) auth()->id());

        return ['proposals' => self::withIds(SpecProposals::from($read['answer'], $files, $questions, array_keys($articleOf)), $articleOf, $attributeOf), 'model' => $read['model']];
    }

    /**
     * Reads the measuring points of pumps from the PDFs, also for one sub-article: the PDF then often hangs on its article group.
     *
     * @param  list<string>  $articleIds  the article itself, or variants of the article group
     * @return array{proposals: list<CurveProposal>, model: string} `article` of a proposal is an id
     *
     * @throws OrderDocumentFailed when there is no PDF, AI is off or not set up, the ceiling is reached or reading failed
     */
    public function readCurves(Article $article, array $articleIds): array
    {
        $rows = $this->curves->isOn($article) ? array_values(array_filter($this->curves->rows($article), static fn (array $row): bool => in_array($row['id'], $articleIds, true))) : [];
        if ($rows === []) {
            throw new OrderDocumentFailed('nothing_asked', 'Er is geen artikel met een pompcurve om te lezen. Vernieuw de pagina.', 422);
        }
        $owner = $this->values->ownerOf($article);
        $articleOf = [];
        $targets = [];
        foreach ($this->targets($owner, $rows) as $index => $text) {
            $articleOf['a'.($index + 1)] = $rows[$index]['id'];
            $targets[] = ['key' => 'a'.($index + 1), 'text' => $text];
        }
        $apiKey = $this->apiKey('Lezen');
        $model = $this->settings->string('aiModel');
        $model = array_key_exists($model, AiModels::SELECTABLE) ? $model : AiModels::DEFAULT;
        $files = $this->files($owner, $articleOf, withPictures: false);
        $read = $this->ask(fn (): array => $this->curveReader->readCurves($apiKey, $model, $files, $targets));
        $this->usage->record('pompcurve_pdf', $read['model'], $read['usage'] ?? [], auth()->id() === null ? null : (string) auth()->id());

        return ['proposals' => array_map(static fn (array $proposal): array => [...$proposal, 'article' => $articleOf[$proposal['article']]],
            PumpCurveProposals::from($read['answer'], $files, array_keys($articleOf))), 'model' => $read['model']];
    }

    /**
     * The variants of the series in the PDFs of a main product that it does not have yet, and the ones that are not stocked.
     * Without a PDF of the main product itself nothing is asked: a PDF of one variant says nothing about the series.
     *
     * `numbers` are the manufacturer numbers in those PDFs, to check what the user fills in (Melding: TAK-0643); `pdf` tells whether there was a PDF to read.
     *
     * @return array{pdf: bool, missing: list<Missing>, unstocked: list<array{id: string, name: string}>, numbers: list<PdfNumber>}
     *
     * @throws OrderDocumentFailed when AI is off or not set up, the ceiling is reached or reading failed
     */
    public function missingVariants(Article $article): array
    {
        if (! $article->is_group || ! ArticleDocument::query()->where('article_id', $article->id)->exists()) {
            return ['pdf' => false, 'missing' => [], 'unstocked' => self::unstocked($article), 'numbers' => []];
        }
        $keys = [];
        $targets = [];
        foreach ($this->existingVariants($article) as $id => $variant) {
            $keys[$id] = 'a'.(count($keys) + 1);
            $targets[] = ['key' => $keys[$id], 'text' => $variant['target']];
        }
        $apiKey = $this->apiKey('Lezen');
        $model = $this->settings->string('aiModel');
        $model = array_key_exists($model, AiModels::SELECTABLE) ? $model : AiModels::DEFAULT;
        $files = $this->files($article, [], withPictures: false);
        $read = $this->ask(fn (): array => $this->variantReader->readVariants($apiKey, $model, $files, $targets));
        $this->usage->record('varianten_pdf', $read['model'], $read['usage'] ?? [], auth()->id() === null ? null : (string) auth()->id());
        $brand = $article->main_group_id === null ? null : Brand::query()->whereKey($article->main_group_id)->value('name');
        // Again after the answer, which can take a minute: a variant that was added or marked "Niet voeren" meanwhile is not missing.
        $unstocked = self::unstocked($article);
        $existing = [];
        foreach ($this->existingVariants($article) as $id => $variant) {
            $existing[$keys[$id] ?? 'n'.count($existing)] = ['label' => $variant['label'], 'text' => $variant['text']];
        }

        $names = array_column($files, 'name', 'key');

        return [
            'pdf' => true,
            'missing' => MissingVariants::from($read['answer'], $names, $existing, array_column($unstocked, 'name'), $article->name.' '.(is_string($brand) ? $brand : '')),
            'unstocked' => $unstocked,
            'numbers' => PdfNumbers::from($read['answer'], $names, array_flip($keys)),
        ];
    }

    /**
     * @return list<array{id: string, name: string}>
     */
    private static function unstocked(Article $article): array
    {
        return array_values(SeriesVariant::query()->select(['id', 'name'])->where('group_id', $article->id)->whereNull('article_id')->orderBy('name')->get()
            ->map(static fn (SeriesVariant $variant): array => ['id' => $variant->id, 'name' => $variant->name])->all());
    }

    /**
     * The variants under a main product by id: how the AI sees one (`target`), its name for the user and everything that names it. An
     * archived one counts too: it is not missing.
     *
     * @return array<string, array{target: string, label: string, text: string}>
     */
    private function existingVariants(Article $article): array
    {
        $rows = array_values(Article::query()->select(['id', 'code', 'name', 'sub_values'])->where('group_id', $article->id)->orderBy('sub_sort')->orderBy('code')->get()
            ->map(static fn (Article $variant): array => ['id' => $variant->id, 'code' => $variant->code, 'name' => $variant->name, 'label' => implode(' ', array_map('strval', array_values($variant->sub_values)))])->all());
        $variants = [];
        foreach ($rows === [] ? [] : $this->targets($article, $rows) as $index => $target) {
            $fields = json_decode($target, true);
            $variants[$rows[$index]['id']] = ['target' => $target, 'label' => $rows[$index]['label'] ?: $rows[$index]['name'],
                'text' => is_array($fields) ? implode(' ', array_filter(Arr::flatten(Arr::except($fields, ['artikelgroep', 'merk'])), 'is_string')) : ''];
        }

        return $variants;
    }

    /**
     * Searches the internet. Only a page that the search really returned, over https, counts as a source.
     *
     * @param  list<string>  $articleIds  the article itself, or variants of the article group
     * @param  list<string>  $attributeIds  attributes of its category
     * @param  array<string, list<string>>  $known  attribute id => spellings of the values on the screen that are not saved yet
     * @param  array<string, array<string, string>>  $filled  article id => attribute id => value on the screen: tells which row of a table belongs to the article
     * @return array{proposals: list<Proposal>, model: string} `source` of a proposal is the address of the page
     *
     * @throws OrderDocumentFailed when AI is off or not set up, the ceiling is reached or the search failed
     */
    public function lookUp(Article $article, array $articleIds, array $attributeIds, array $known = [], array $filled = []): array
    {
        [$articleOf, $targets, $attributeOf, $questions] = $this->question($article, $articleIds, $attributeIds, $known, $filled);
        $apiKey = $this->apiKey('Opzoeken');
        $model = $this->settings->string('relatedAiModel');
        $model = array_key_exists($model, AiModels::SELECTABLE) ? $model : AiModels::LIGHT;
        $found = $this->ask(fn (): array => $this->searcher->search($apiKey, $model, $questions, $targets));
        $this->usage->record('kenmerken_zoeken', $found['model'], $found['usage'] ?? [], auth()->id() === null ? null : (string) auth()->id());
        $pages = [];
        foreach ($found['urls'] as $url) {
            if (str_starts_with($url, 'https://') && filter_var($url, FILTER_VALIDATE_URL) !== false) {
                $pages[] = ['key' => $url, 'kind' => SpecProposals::WEB, 'name' => $url, 'article' => ''];
            }
        }

        return ['proposals' => self::withIds(SpecProposals::from($found['answer'], $pages, $questions, array_keys($articleOf)), $articleOf, $attributeOf), 'model' => $found['model']];
    }

    /**
     * What to ask, with short keys instead of ids: fewer tokens, and the AI cannot mix them up.
     *
     * @param  list<string>  $articleIds
     * @param  list<string>  $attributeIds
     * @param  array<string, list<string>>  $known
     * @param  array<string, array<string, string>>  $filled
     * @return array{array<string, string>, list<SpecTarget>, array<string, string>, list<SpecQuestion>} article ids by key, the articles, attribute ids by key, the attributes
     *
     * @throws OrderDocumentFailed
     */
    private function question(Article $article, array $articleIds, array $attributeIds, array $known, array $filled): array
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
        $articleOf = [];
        $targets = [];
        $names = array_column($grid['attributes'], 'name', 'id');
        foreach ($rows as $index => $row) {
            $articleOf['a'.($index + 1)] = $row['id'];
            foreach ($filled[$row['id']] ?? [] as $id => $value) {
                if (isset($names[$id])) {
                    $rows[$index]['filled'][$names[$id]] = $value;
                }
            }
        }
        foreach ($this->targets($article, $rows) as $index => $text) {
            $targets[] = ['key' => 'a'.($index + 1), 'text' => $text];
        }
        $attributeOf = [];
        $questions = [];
        $known = $this->known($grid, $attributes, $known);
        $hints = SpecAttribute::query()->whereIn('id', array_column($attributes, 'id'))->get(['id', 'search_hints'])->mapWithKeys(static fn (SpecAttribute $attribute): array => [$attribute->id => $attribute->search_hints])->all();
        foreach ($attributes as $index => $attribute) {
            $key = 'k'.($index + 1);
            $attributeOf[$key] = $attribute['id'];
            $questions[] = ['key' => $key, 'name' => $attribute['name'], 'type' => $attribute['type'], 'unit' => $attribute['unit'], 'choices' => $attribute['choices'], 'multiple' => $attribute['multiple'], 'known' => $known[$attribute['id']] ?? [], 'hints' => $hints[$attribute['id']] ?? ''];
        }

        return [$articleOf, $targets, $attributeOf, $questions];
    }

    /**
     * The spellings of each text attribute that are in use: on the screen, then of this article and the default of its
     * category, then of the other articles, the most used first. One that is not written as we write it is no example
     * ("STAINLESS STEEL 304"), nor is a long text (Melding: TAK-0641).
     *
     * @param  Grid  $grid
     * @param  list<SchemaRow>  $attributes
     * @param  array<string, list<string>>  $onScreen
     * @return array<string, list<string>>
     */
    private function known(array $grid, array $attributes, array $onScreen): array
    {
        $texts = array_values(array_filter($attributes, static fn (array $attribute): bool => $attribute['type'] === SpecAttribute::TEXT));
        $used = [];
        $rows = ArticleSpecValue::query()->toBase()->whereIn('spec_attribute_id', array_column($texts, 'id'))
            ->selectRaw('spec_attribute_id, "values"->>0 as spelling, count(*) as uses')->groupByRaw('spec_attribute_id, "values"->>0')
            ->orderByDesc('uses')->orderBy('spelling')->limit(1000)->get();
        foreach ($rows as $row) {
            if (is_string($row->spec_attribute_id) && is_string($row->spelling)) {
                $used[$row->spec_attribute_id][] = $row->spelling;
            }
        }
        $known = [];
        foreach ($texts as $attribute) {
            $own = array_merge(...array_map(static fn (array $row): array => $row['values'][$attribute['id']] ?? [], [...($grid['group'] === null ? [] : [$grid['group']]), ...$grid['rows']]));
            $all = [...$onScreen[$attribute['id']] ?? [], ...$own, ...$attribute['default_values'], ...$used[$attribute['id']] ?? []];
            $known[$attribute['id']] = array_slice(array_values(array_unique(array_filter($all,
                static fn (string $value): bool => $value !== '' && mb_strlen($value) <= self::MAX_KNOWN_LENGTH && SpecWording::dutch($value) === $value))), 0, self::MAX_KNOWN);
        }

        return $known;
    }

    /**
     * The Dutch text for values on the screen, also saved ones: reading leaves a filled field alone, so an English text from
     * before would stay (Melding: TAK-0641). Without a text that needs the AI there is no request.
     * When the AI fails, what needs no AI still comes back, with the reason in `problem`.
     *
     * @param  list<Text>  $texts  `attribute` is an id
     * @return array{changes: list<Change>, problem: string}
     */
    public function dutch(Article $article, array $texts): array
    {
        $names = [];
        foreach ($this->values->grid($article)['attributes'] as $attribute) {
            if ($attribute['type'] === SpecAttribute::TEXT) {
                $names[$attribute['id']] = $attribute['name'];
            }
        }
        $texts = array_values(array_filter($texts, static fn (array $row): bool => isset($names[$row['attribute']])));
        $questions = [];
        foreach (SpecDutch::unsure($texts) as $index => $row) {
            $questions[] = ['key' => 't'.($index + 1), 'attribute' => $names[$row['attribute']], 'text' => $row['text']];
        }
        if ($questions === []) {
            return ['changes' => SpecDutch::changes($texts, []), 'problem' => ''];
        }
        try {
            $apiKey = $this->apiKey('Vertalen');
            $read = $this->ask(fn (): array => $this->translator->translate($apiKey, AiModels::LIGHT, $questions));
        } catch (OrderDocumentFailed $error) {
            return ['changes' => SpecDutch::changes($texts, []), 'problem' => $error->getMessage()];
        }
        $this->usage->record('kenmerken_pdf', $read['model'], $read['usage'] ?? [], auth()->id() === null ? null : (string) auth()->id());

        return ['changes' => SpecDutch::changes($texts, $read['answer']), 'problem' => ''];
    }

    /**
     * Runs one request within the daily AI ceiling; given back when the service itself failed.
     *
     * @template T
     *
     * @param  callable(): T  $request
     * @return T
     *
     * @throws OrderDocumentFailed
     */
    private function ask(callable $request): mixed
    {
        if (! $this->quota->take()) {
            throw new OrderDocumentFailed('daily_limit', 'Het dagelijkse maximum voor AI-verzoeken is bereikt. Probeer het morgen opnieuw.', 429);
        }
        try {
            return $request();
        } catch (OrderDocumentFailed $error) {
            if (in_array($error->errorCode, ['auth', 'no_credit', 'rate_limited', 'api_error', 'unreachable'], true)) {
                $this->quota->release();
            }
            throw $error;
        }
    }

    /**
     * @param  list<Proposal>  $proposals
     * @param  array<string, string>  $articleOf
     * @param  array<string, string>  $attributeOf
     * @return list<Proposal>
     */
    private static function withIds(array $proposals, array $articleOf, array $attributeOf): array
    {
        return array_map(static fn (array $proposal): array => [...$proposal, 'article' => $articleOf[$proposal['article']], 'attribute' => $attributeOf[$proposal['attribute']]], $proposals);
    }

    private function apiKey(string $what): string
    {
        if (! $this->settings->bool('aiEnabled')) {
            throw new OrderDocumentFailed('disabled', $what.' met AI staat uit (Beheer > Koppelingen > AI-sleutel).', 409);
        }
        $apiKey = $this->settings->string('anthropicApiKey');
        if ($apiKey === '') {
            throw new OrderDocumentFailed('not_configured', $what.' is niet ingesteld: een beheerder kan de API-sleutel invullen bij Beheer > Koppelingen > AI-sleutel.', 409);
        }

        return $apiKey;
    }

    /**
     * How the AI recognises each article in a data sheet of a series: codes, name, variant and the numbers of the suppliers.
     *
     * @param  list<array{id: string, code: string, name: string, label: string, filled?: array<string, string>, ...}>  $rows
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
            'ingevuld' => $row['filled'] ?? [],
        ]), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), $rows);
    }

    /**
     * The PDFs and pictures of the article and of the asked variants: of the article its first pictures, of a variant only
     * the main one, and extra pictures only as long as they fit (Melding: TAK-0634). The size is checked before anything is decrypted. The
     * shared files come first and so get the same keys in every request for a large group: the AI then reads them from its cache.
     *
     * @param  array<string, string>  $articleOf  key => article id
     * @return list<SpecFile>
     */
    private function files(Article $article, array $articleOf, bool $withPictures = true): array
    {
        $keyOf = array_flip($articleOf);
        $ids = array_values(array_unique([$article->id, ...array_values($articleOf)]));
        $documents = ArticleDocument::query()->whereIn('article_id', $ids)->orderBy('created_at')->orderBy('id')->get(ArticleDocument::DESCRIPTION);
        $byArticle = ArticleImage::inOrder()->whereIn('article_id', $withPictures ? $ids : [])->get(ArticleImage::DESCRIPTION)->groupBy('article_id')->sortKeys();
        $images = $byArticle->map(static fn (Collection $pictures): ?ArticleImage => $pictures->first())->filter()->values();
        if ($documents->isEmpty() && $images->isEmpty()) {
            throw new OrderDocumentFailed('no_documents', $withPictures
                ? 'Dit artikel heeft geen PDF en geen foto. Voeg er eerst een toe bij "Afbeelding en PDF\'s".'
                : 'Dit artikel heeft geen PDF. Voeg er eerst een toe bij "Afbeelding en PDF\'s".', 422);
        }
        $sizes = [...$documents->map(static fn (ArticleDocument $document): int => $document->size_bytes)->all(), ...$images->map(static fn (ArticleImage $image): int => $image->size_bytes)->all()];
        if (array_sum($sizes) > self::MAX_BYTES) {
            throw new OrderDocumentFailed('too_large', 'De PDF\'s en foto\'s van dit artikel zijn samen te groot om te lezen (hoogstens 20 MB). Verwijder een PDF.', 422);
        }
        $room = self::MAX_BYTES - array_sum($sizes);
        foreach ($byArticle->get($article->id)?->slice(1, self::MAX_PICTURES - 1) ?? [] as $extra) {
            if ($extra->size_bytes <= $room) {
                $room -= $extra->size_bytes;
                $images->push($extra);
            }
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
                $picture = ($image->article_id === $article->id) === $shared ? $this->media->imageOfArticle($image->article_id, hash: $image->content_hash) : null;
                if ($picture !== null) {
                    $files[] = ['key' => 'b'.(count($files) + 1), 'kind' => SpecProposals::PHOTO, 'name' => $image->name, 'article' => $owner($image->article_id),
                        'media_type' => $picture['mime'], 'base64' => base64_encode($picture['bytes'])];
                }
            }
        }

        return $files;
    }
}
