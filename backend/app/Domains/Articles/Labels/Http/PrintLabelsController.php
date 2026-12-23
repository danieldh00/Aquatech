<?php

namespace App\Domains\Articles\Labels\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\Labels\LabelPdf;
use App\Domains\Articles\Labels\LabelTemplates;
use App\Domains\Audit\AuditLog;
use App\Domains\Team\SensitiveData;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/**
 * POST /api/articles/labels: the labels as a PDF on the size of the label, one label per page (right `voorraad`).
 * Nothing is printed when one label cannot be made; the reasons come back per article.
 */
final class PrintLabelsController
{
    public function __invoke(PrintLabelsRequest $request, LabelTemplates $templates, AuditLog $audit): Response|JsonResponse
    {
        $config = $templates->config();
        $wanted = $request->string('template')->toString();
        $template = null;
        foreach ($config['templates'] as $candidate) {
            if ($candidate['key'] === ($wanted === '' ? $config['default_key'] : $wanted)) {
                $template = $candidate;
            }
        }
        if ($template === null) {
            throw ValidationException::withMessages(['template' => 'Dit etiketsjabloon bestaat niet (meer).']);
        }

        if (SensitiveData::hides(SensitiveData::ARTICLE_PRICE, $request->user())) {
            $template['show_price'] = false;
        }

        $quantities = $request->quantities();
        $articles = Article::query()->select(['id', 'code', 'name', 'ean', 'sale_price_cents', 'vat_rate'])->whereIn('id', array_keys($quantities))->get()->keyBy('id');
        if ($articles->count() !== count($quantities)) {
            return new JsonResponse(['message' => 'Artikel niet gevonden.'], 404);
        }
        $entries = [];
        foreach ($quantities as $id => $qty) {
            $article = $articles[$id];
            $entries[] = ['article' => ['code' => $article->code, 'name' => $article->name, 'ean' => $article->ean, 'sale_price_cents' => $article->sale_price_cents, 'vat_rate' => $article->vat_rate], 'qty' => $qty];
        }

        $built = LabelPdf::build($template, $entries);
        if (! isset($built['pdf'])) {
            $problems = $built['problems'] ?? [];
            $message = 'Niet af te drukken: '.implode('; ', array_slice($problems, 0, 5)).(count($problems) > 5 ? ' (en '.(count($problems) - 5).' meer)' : '').'.';
            throw ValidationException::withMessages(['items' => $message]);
        }
        /** @var User $actor */
        $actor = $request->user();
        $audit->record('articles.labels_printed', $actor->id, ['template' => $template['key'], 'articles' => count($entries), 'labels' => $built['count'] ?? 0]);

        return new Response($built['pdf'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="etiketten.pdf"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
