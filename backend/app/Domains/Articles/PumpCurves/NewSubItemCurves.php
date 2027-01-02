<?php

namespace App\Domains\Articles\PumpCurves;

use App\Domains\Articles\Article;
use App\Domains\Articles\Media\ArticleDocument;
use App\Domains\Articles\Specs\ArticleSpecReading;
use App\Domains\Purchasing\Documents\OrderDocumentFailed;
use Illuminate\Support\Facades\DB;

/**
 * Gives every new sub-article its pump curve from the PDF of its main product (Melding: TAK-0668). Mostly the reading that
 * found the missing variants has it already; otherwise a job reads the PDFs once for the whole series. What is not sure gets a
 * note and stays out of the webshop until somebody saved it.
 */
final readonly class NewSubItemCurves
{
    private const string ROW_UNKNOWN = 'Niet duidelijk welke rij uit de PDF van het hoofdproduct bij deze pomp hoort.';

    public function __construct(private PumpCurves $curves, private ArticleSpecReading $reading) {}

    /** After the sub-article is saved, with its number and its name in the PDF. A mistake here never undoes the sub-article. */
    public function fillLater(Article $group, string $subId): void
    {
        DB::afterCommit(fn () => rescue(fn () => $this->start($group, $subId)));
    }

    private function start(Article $group, string $subId): void
    {
        if (! $this->curves->isOn($group) || ! ArticleDocument::query()->where('article_id', $group->id)->exists()) {
            return;
        }
        PumpCurve::query()->firstOrCreate(['article_id' => $subId], ['points' => [], 'pending' => true]);
        if (! $this->fill($group)) {
            ReadSeriesCurvesJob::dispatch($group->id);
        }
    }

    /** Reads the PDFs when that is still needed and fills in every sub-article that waits. */
    public function read(Article $group): void
    {
        if ($this->fill($group)) {
            return;
        }
        try {
            $this->reading->missingVariants($group);
        } catch (OrderDocumentFailed $error) {
            // Without AI nobody expects a curve.
            $this->giveUp($group->id, in_array($error->errorCode, ['disabled', 'not_configured'], true) ? '' : $error->getMessage());

            return;
        }
        if (! $this->fill($group, mustBeComplete: false)) {
            $this->giveUp($group->id, '');
        }
    }

    /** No sub-article waits any longer; with a reason it says so. */
    public function giveUp(string $groupId, string $reason): void
    {
        $waiting = PumpCurve::query()->where('pending', true)->whereIn('article_id', Article::query()->select('id')->where('group_id', $groupId));
        $reason === '' ? $waiting->delete() : $waiting->update(['pending' => false, 'note' => mb_substr('De punten zijn niet vanzelf ingevuld. '.$reason, 0, 300)]);
    }

    /** Whether the last reading could tell; then every sub-article that waited has its points or a note. */
    private function fill(Article $group, bool $mustBeComplete = true): bool
    {
        $waiting = Article::query()->where('group_id', $group->id)->whereIn('id', PumpCurve::query()->select('article_id')->where('pending', true))->get();
        foreach ($waiting as $sub) {
            $found = $this->reading->curveOf($group, $sub, $mustBeComplete);
            if ($found === null) {
                return false;
            }
            // A PDF without any curve, such as a manual: nobody has to look at that.
            if (! $found['any']) {
                PumpCurve::query()->where('article_id', $sub->id)->where('pending', true)->delete();

                continue;
            }
            // Only while it waits: points that somebody typed meanwhile stay.
            PumpCurve::query()->where('article_id', $sub->id)->where('pending', true)->update([
                'points' => json_encode($found['curve']['points'] ?? [], JSON_THROW_ON_ERROR),
                'note' => mb_substr($found['curve'] === null ? self::ROW_UNKNOWN : $found['curve']['doubt'], 0, 300),
                'pending' => false,
            ]);
        }

        return true;
    }
}
