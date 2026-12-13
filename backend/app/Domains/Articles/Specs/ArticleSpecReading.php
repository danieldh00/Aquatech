<?php

namespace App\Domains\Articles\Specs;

use App\Domains\Articles\Article;
use App\Domains\Articles\Media\ArticleDocument;
use App\Domains\Articles\Media\ArticleMedia;
use App\Domains\Planner\Recognition\AiDailyQuota;
use App\Domains\Purchasing\Documents\OrderDocumentFailed;
use App\Domains\Settings\AiModels;
use App\Domains\Settings\AiUsageRecorder;
use App\Domains\Settings\Settings;

/**
 * Reads the specifications from the PDFs of an article with the organisation's own AI: checks that AI is on and set
 * up, takes one request from the daily AI ceiling (given back when the service itself failed), validates the answer
 * with SpecValidator and adds only new names to the specifications of the article.
 */
final class ArticleSpecReading
{
    public function __construct(private readonly Settings $settings, private readonly AiDailyQuota $quota, private readonly ArticleSpecReader $reader, private readonly AiUsageRecorder $usage, private readonly ArticleMedia $media) {}

    /**
     * @return array{added: list<array{name: string, value: string}>, skipped: int, model: string}
     *
     * @throws OrderDocumentFailed when there is no PDF, the article is a sub-article, AI is off or not set up, the ceiling is reached or reading failed
     */
    public function read(Article $article): array
    {
        if ($article->group_id !== null) {
            throw new OrderDocumentFailed('sub_article', 'Een subartikel volgt zijn artikelgroep: lees de specificaties bij de artikelgroep.', 422);
        }
        $documents = ArticleDocument::query()->where('article_id', $article->id)->orderBy('created_at')->get(ArticleDocument::DESCRIPTION);
        if ($documents->isEmpty()) {
            throw new OrderDocumentFailed('no_documents', 'Dit artikel heeft geen PDF. Voeg eerst een PDF toe.', 422);
        }
        if (! $this->settings->bool('aiEnabled')) {
            throw new OrderDocumentFailed('disabled', 'Lezen met AI staat uit (Beheer > Instellingen > AI).', 409);
        }
        $apiKey = $this->settings->string('anthropicApiKey');
        if ($apiKey === '') {
            throw new OrderDocumentFailed('not_configured', 'Lezen is niet ingesteld: een beheerder kan de API-sleutel invullen bij Beheer > Instellingen > AI.', 409);
        }
        $model = $this->settings->string('aiModel');
        $model = array_key_exists($model, AiModels::SELECTABLE) ? $model : AiModels::DEFAULT;
        if (! $this->quota->take()) {
            throw new OrderDocumentFailed('daily_limit', 'Het dagelijkse maximum voor AI-verzoeken is bereikt. Probeer het morgen opnieuw.', 429);
        }
        $files = [];
        foreach ($documents as $document) {
            $files[] = ['name' => $document->name, 'base64' => base64_encode($this->media->documentBytes($document))];
        }
        try {
            $read = $this->reader->read($apiKey, $model, $files);
        } catch (OrderDocumentFailed $error) {
            if (in_array($error->errorCode, ['auth', 'no_credit', 'rate_limited', 'api_error', 'unreachable'], true)) {
                $this->quota->release();
            }
            throw $error;
        }
        $this->usage->record('kenmerken_pdf', $read['model'], $read['usage'] ?? [], auth()->id() === null ? null : (string) auth()->id());
        $result = SpecValidator::validate($read['answer'], array_map(fn (array $file): string => $file['name'], $files), $article->specifications);
        if ($result['added'] !== []) {
            $article->forceFill(['specifications' => [...$article->specifications, ...$result['added']]])->save();
        }

        return [...$result, 'model' => $read['model']];
    }
}
