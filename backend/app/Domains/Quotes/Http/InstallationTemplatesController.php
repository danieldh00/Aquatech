<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Quotes\Installation\ArticleFacts;
use App\Domains\Quotes\Installation\InstallationChoices;
use App\Domains\Quotes\Installation\InstallationTemplates;
use App\Domains\Quotes\QuoteData;
use App\Domains\Team\SensitiveData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The templates of an installation post (ADR 0172, Melding: TAK-0361). Using one is for everyone with the right `offertes`,
 * changing the list needs `instellingen.bewerken` (on the route).
 *
 * @phpstan-import-type InstallationTemplate from InstallationTemplates
 */
final class InstallationTemplatesController
{
    public function __construct(private readonly InstallationChoices $choices) {}

    public function index(InstallationTemplates $templates): JsonResponse
    {
        return $this->list($templates);
    }

    /** The post of a template for a number of units, with the article prices of the customer. */
    public function post(InstallationTemplatePostRequest $request, string $template, InstallationTemplates $templates, ArticleFacts $facts): JsonResponse
    {
        $found = $templates->find($template);
        if ($found === null) {
            throw new NotFoundHttpException;
        }
        $defaults = array_values(array_filter(array_column($found['choices'], 'default_article_id'), is_string(...)));
        $post = InstallationTemplates::post($found, $request->quantityHundredths(), $facts->of($defaults, $request->customerId(), true));
        $post['parts'] = $facts->priced($post['parts'], $request->customerId());

        return new JsonResponse(['name' => $found['name'], 'post' => QuoteData::post($post)]);
    }

    public function save(InstallationTemplateRequest $request, InstallationTemplates $templates, AuditLog $audit): JsonResponse
    {
        $saved = $templates->save($request->template(), keepPrices: SensitiveData::hides(SensitiveData::PROJECT, $request->user()));
        if ($saved === null) {
            throw ValidationException::withMessages(['template.name' => 'Er is al een sjabloon met deze naam, of de lijst is vol (hoogstens '.InstallationTemplates::MAX_TEMPLATES.').']);
        }
        $audit->record('installatiesjabloon_bewaard', QuoteAccess::user($request)->id, ['naam' => $saved['name']]);

        return $this->list($templates);
    }

    public function destroy(Request $request, string $template, InstallationTemplates $templates, AuditLog $audit): JsonResponse
    {
        $removed = $templates->remove($template);
        if ($removed === null) {
            throw new NotFoundHttpException;
        }
        $audit->record('installatiesjabloon_verwijderd', QuoteAccess::user($request)->id, ['naam' => $removed['name']]);

        return $this->list($templates);
    }

    private function list(InstallationTemplates $templates): JsonResponse
    {
        return (new JsonResponse(['templates' => array_map(static fn (array $template): array => [
            'id' => $template['id'], 'name' => $template['name'], 'kind' => $template['kind'], 'unit' => $template['unit'],
            'unit_minutes_hundredths' => $template['unit_minutes_hundredths'], 'unit_amount_cents' => $template['unit_amount_cents'],
            'parts' => array_map(QuoteData::part(...), $template['parts']),
            'choices' => $template['choices'], 'time_choice' => $template['time_choice'], 'show_contents' => $template['show_contents'],
        ], $templates->all()), 'categories' => $this->choices->categories()]))->header('Cache-Control', 'no-store');
    }
}
