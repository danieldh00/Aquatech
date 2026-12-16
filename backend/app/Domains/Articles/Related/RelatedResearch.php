<?php

namespace App\Domains\Articles\Related;

use App\Domains\Articles\Article;
use App\Domains\Articles\Brand;
use App\Domains\Articles\Http\RelatedResponse;
use App\Domains\Articles\Specs\BulkDailyQuota;
use App\Domains\Purchasing\Documents\OrderDocumentFailed;
use App\Domains\Settings\AiModels;
use App\Domains\Settings\AiUsageRecorder;
use App\Domains\Settings\Settings;
use Illuminate\Support\Facades\DB;

/**
 * Looks up the "Past bij" links of one article with the organisation's own AI: checks that AI is on and set up, takes
 * one article from the daily ceiling `relatedAiDailyItems` (given back when the service itself failed), validates the
 * answer with RelatedValidator and adds only new links; links set by hand stay.
 */
final class RelatedResearch
{
    public function __construct(private readonly Settings $settings, private readonly BulkDailyQuota $quota, private readonly RelatedResearcher $researcher, private readonly AiUsageRecorder $usage) {}

    /**
     * @return int the number of links added
     *
     * @throws OrderDocumentFailed when the article is a sub-article, AI is off or not set up, the ceiling is reached or the lookup failed
     */
    public function lookup(Article $article): int
    {
        if ($article->group_id !== null) {
            throw new OrderDocumentFailed('sub_article', 'Een subartikel volgt zijn artikelgroep.', 422);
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
        if (! $this->quota->take(BulkDailyQuota::RELATED)) {
            throw new OrderDocumentFailed('daily_limit', 'Het dagelijkse maximum voor Past bij-opzoeken is bereikt. De rest volgt bij de volgende ronde.', 429);
        }
        try {
            $found = $this->researcher->research($apiKey, $model, $this->fields($article));
        } catch (OrderDocumentFailed $error) {
            if (in_array($error->errorCode, ['auth', 'no_credit', 'rate_limited', 'api_error', 'unreachable'], true)) {
                $this->quota->release(BulkDailyQuota::RELATED);
            }
            throw $error;
        }
        $this->usage->record('past_bij_zoeken', $found['model'], $found['usage'] ?? [], null);
        $pages = array_values(array_filter($found['urls'], fn (string $url): bool => str_starts_with($url, 'https://')));

        return DB::transaction(function () use ($article, $found, $pages): int {
            $locked = Article::query()->lockForUpdate()->findOrFail($article->id);
            $locked->forceFill(['related_looked_up_at' => now()])->save();
            $existing = $locked->related()->pluck('related_id')->map(fn (mixed $id): string => is_string($id) ? $id : '')->all();
            $room = RelatedResponse::MAX_LINKS - count($existing);
            if ($room <= 0) {
                return 0;
            }
            $ids = array_values(array_diff(RelatedValidator::validate($found['answer'], $pages, $locked, $room), $existing));
            $max = $locked->related()->max('sort');
            $sort = (is_numeric($max) ? (int) $max : -1) + 1;
            foreach ($ids as $position => $id) {
                $locked->related()->create(['related_id' => $id, 'sort' => $sort + $position]);
            }

            return count($ids);
        });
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
