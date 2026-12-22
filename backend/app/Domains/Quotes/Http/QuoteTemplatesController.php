<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Quotes\QuoteTemplates;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The quote templates (ADR 0112). Choosing one is for everyone with the right `offertes`; saving and removing one is
 * for `beheer`, like the old app.
 */
final class QuoteTemplatesController
{
    public function index(QuoteTemplates $templates): JsonResponse
    {
        return $this->list($templates);
    }

    public function save(QuoteTemplateRequest $request, QuoteTemplates $templates, AuditLog $audit): JsonResponse
    {
        $user = QuoteAccess::user($request);
        if (! $user->hasRight('instellingen.bewerken')) {
            throw new AccessDeniedHttpException;
        }
        $result = $templates->save($request->template());
        if (! isset($result['template'])) {
            throw ValidationException::withMessages(['template' => ($result['error'] ?? '') === 'too_many'
                ? 'Er kunnen hoogstens '.QuoteTemplates::MAX_TEMPLATES.' sjablonen zijn; verwijder er eerst een.'
                : 'Geef het sjabloon een naam en minstens een tekst of een regel.']);
        }
        $audit->record('offertesjabloon_bewaard', $user->id, ['naam' => $result['template']['name']]);

        return new JsonResponse(['template' => QuoteTemplates::view($result['template']), 'templates' => $this->views($templates)]);
    }

    public function destroy(Request $request, string $template, QuoteTemplates $templates, AuditLog $audit): JsonResponse
    {
        $user = QuoteAccess::user($request);
        if (! $user->hasRight('instellingen.bewerken')) {
            throw new AccessDeniedHttpException;
        }
        $removed = $templates->remove($template);
        if ($removed === null) {
            throw new NotFoundHttpException;
        }
        $audit->record('offertesjabloon_verwijderd', $user->id, ['naam' => $removed['name']]);

        return $this->list($templates);
    }

    private function list(QuoteTemplates $templates): JsonResponse
    {
        return (new JsonResponse(['templates' => $this->views($templates)]))->header('Cache-Control', 'no-store');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function views(QuoteTemplates $templates): array
    {
        return array_map(QuoteTemplates::view(...), $templates->all());
    }
}
