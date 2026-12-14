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
use Illuminate\Support\Facades\DB;

/**
 * Reads the specifications from the PDFs of an article with the organisation's own AI: checks that AI is on and set
 * up, takes one request from the daily AI ceiling (given back when the service itself failed), validates the answer
 * with SpecValidator and adds only new names to the specifications of the article.
 */
final class ArticleSpecReading
{
    /** All PDFs together stay under the request limit of the AI service. */
    private const int MAX_BYTES = 20_000_000;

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
            throw new OrderDocumentFailed('disabled', 'Lezen met AI staat uit (Beheer > Koppelingen > AI-sleutel).', 409);
        }
        $apiKey = $this->settings->string('anthropicApiKey');
        if ($apiKey === '') {
            throw new OrderDocumentFailed('not_configured', 'Lezen is niet ingesteld: een beheerder kan de API-sleutel invullen bij Beheer > Koppelingen > AI-sleutel.', 409);
        }
        $model = $this->settings->string('aiModel');
        $model = array_key_exists($model, AiModels::SELECTABLE) ? $model : AiModels::DEFAULT;
        $files = [];
        $total = 0;
        foreach ($documents as $document) {
            $total += $document->size_bytes;
            if ($total > self::MAX_BYTES) {
                throw new OrderDocumentFailed('too_large', 'De PDF\'s van dit artikel zijn samen te groot om te lezen (hoogstens 20 MB). Verwijder een PDF.', 422);
            }
            $files[] = ['name' => $document->name, 'base64' => base64_encode($this->media->documentBytes($document))];
        }
        if (! $this->quota->take()) {
            throw new OrderDocumentFailed('daily_limit', 'Het dagelijkse maximum voor AI-verzoeken is bereikt. Probeer het morgen opnieuw.', 429);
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
            // Validate again on the locked row: a save or a second read may have added names meanwhile.
            DB::transaction(function () use ($article, $files, $read, &$result): void {
                $locked = Article::query()->lockForUpdate()->findOrFail($article->id);
                $result = SpecValidator::validate($read['answer'], array_map(fn (array $file): string => $file['name'], $files), $locked->specifications);
                if ($result['added'] !== []) {
                    $locked->forceFill(['specifications' => [...$locked->specifications, ...$result['added']]])->save();
                }
                $article->setRawAttributes($locked->getAttributes(), true);
            });
        }

        return [...$result, 'model' => $read['model']];
    }
}
