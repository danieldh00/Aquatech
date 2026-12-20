<?php

namespace App\Domains\Articles\Specs;

use App\Domains\Articles\Article;
use App\Domains\Articles\Brand;
use App\Domains\Planner\Recognition\AiDailyQuota;
use App\Domains\Purchasing\Documents\OrderDocumentFailed;
use App\Domains\Settings\AiModels;
use App\Domains\Settings\AiUsageRecorder;
use App\Domains\Settings\Settings;
use Illuminate\Support\Facades\DB;

/**
 * Looks up the specifications of an article on the internet with the organisation's own AI: checks that AI is on and
 * set up, takes one request from the daily AI ceiling (given back when the service itself failed), validates the
 * answer with SpecValidator against the pages the search really returned, and adds only new names, as drafts (SpecDrafts).
 */
final class ArticleSpecResearch
{
    public function __construct(private readonly Settings $settings, private readonly AiDailyQuota $quota, private readonly ArticleSpecResearcher $researcher, private readonly AiUsageRecorder $usage, private readonly BulkDailyQuota $bulkQuota) {}

    /**
     * A bulk lookup (`$bulk`) counts against the bulk ceiling (`descriptionBulkDailyItems`) instead of the general AI
     * ceiling. The model is the setting `relatedAiModel`.
     *
     * @return array{added: list<array{name: string, value: string, source: string, quote: string}>, skipped: int, model: string}
     *
     * @throws OrderDocumentFailed when the article is a sub-article, AI is off or not set up, the ceiling is reached or the lookup failed
     */
    public function lookup(Article $article, bool $bulk = false): array
    {
        if ($article->group_id !== null) {
            throw new OrderDocumentFailed('sub_article', 'Een subartikel volgt zijn artikelgroep: zoek de kenmerken bij de artikelgroep.', 422);
        }
        if (! $this->settings->bool('aiEnabled')) {
            throw new OrderDocumentFailed('disabled', 'Opzoeken met AI staat uit (Beheer > Koppelingen > AI-sleutel).', 409);
        }
        $apiKey = $this->settings->string('anthropicApiKey');
        if ($apiKey === '') {
            throw new OrderDocumentFailed('not_configured', 'Opzoeken is niet ingesteld: een beheerder kan de API-sleutel invullen bij Beheer > Koppelingen > AI-sleutel.', 409);
        }
        $model = $this->settings->string('relatedAiModel');
        $model = array_key_exists($model, AiModels::SELECTABLE) ? $model : AiModels::LIGHT;
        if (! ($bulk ? $this->bulkQuota : $this->quota)->take()) {
            throw new OrderDocumentFailed('daily_limit', 'Het dagelijkse maximum voor AI-verzoeken is bereikt. Probeer het morgen opnieuw.', 429);
        }
        try {
            $found = $this->researcher->research($apiKey, $model, $this->fields($article));
        } catch (OrderDocumentFailed $error) {
            if (in_array($error->errorCode, ['auth', 'no_credit', 'rate_limited', 'api_error', 'unreachable'], true)) {
                ($bulk ? $this->bulkQuota : $this->quota)->release();
            }
            throw $error;
        }
        $this->usage->record('kenmerken_zoeken', $found['model'], $found['usage'] ?? [], auth()->id() === null ? null : (string) auth()->id());
        $pages = array_values(array_filter($found['urls'], fn (string $url): bool => str_starts_with($url, 'https://')));
        Article::query()->whereKey($article->id)->update(['specs_looked_up_at' => now()]);
        $result = SpecValidator::validate($found['answer'], $pages, SpecDrafts::taken($article));
        if ($result['added'] !== []) {
            // Validate again on the locked row: a save or a second lookup may have added names meanwhile.
            DB::transaction(function () use ($article, $found, $pages, &$result): void {
                $locked = Article::query()->lockForUpdate()->findOrFail($article->id);
                $result = SpecValidator::validate($found['answer'], $pages, SpecDrafts::taken($locked));
                if ($result['added'] !== []) {
                    SpecDrafts::store($locked, $result['added']);
                }
                $article->setRawAttributes($locked->getAttributes(), true);
            });
        }

        return [...$result, 'model' => $found['model']];
    }

    /**
     * The source fields the search starts from: name, brand, code, EAN and the numbers of the suppliers.
     *
     * @return list<array{label: string, value: string}>
     */
    private function fields(Article $article): array
    {
        $fields = [['label' => 'Naam', 'value' => $article->name], ['label' => 'Artikelcode', 'value' => $article->code]];
        $brand = $article->main_group_id === null ? null : Brand::query()->whereKey($article->main_group_id)->value('name');
        if (is_string($brand) && $brand !== '') {
            $fields[] = ['label' => 'Merk', 'value' => $brand];
        }
        if ($article->ean !== null && $article->ean !== '') {
            $fields[] = ['label' => 'EAN', 'value' => $article->ean];
        }
        $skus = $article->supplierLinks()->where('supplier_sku', '!=', '')->pluck('supplier_sku')->map(fn (mixed $sku): string => is_string($sku) ? $sku : '')->filter()->unique()->values()->all();
        if ($skus !== []) {
            $fields[] = ['label' => 'Artikelnummer van de leverancier', 'value' => implode(', ', $skus)];
        }

        return $fields;
    }
}
