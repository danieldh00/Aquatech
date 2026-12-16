<?php

namespace App\Domains\Mail\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Mail\MailFrame;
use App\Domains\Mail\MailTemplate;
use App\Domains\Mail\MailTemplateCatalog;
use App\Domains\Mail\MailTexts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Beheer > Mail-opmaak > Mailteksten (right `beheer`): list every editable mail text, save or reset one, and draw a
 * preview of a text that is not saved yet in the layout of the organisation. The preview page is the same one the
 * layout preview uses (MailLayoutController::previewPage).
 */
final class MailTemplateController
{
    private const int PREVIEW_SECONDS = 300;

    public function index(MailTexts $texts): JsonResponse
    {
        return $this->view($texts);
    }

    public function update(MailTemplateRequest $request, MailTexts $texts, AuditLog $audit): JsonResponse
    {
        $template = $request->template();
        $texts->save($template['key'], $request->string('subject')->toString(), $request->string('body')->toString());
        $audit->record('mailtekst_gewijzigd', self::userId($request), ['sjabloon' => $template['key']]);

        return $this->view($texts);
    }

    public function destroy(Request $request, string $key, MailTexts $texts, AuditLog $audit): JsonResponse
    {
        abort_if(MailTemplateCatalog::find($key) === null, 404);
        $texts->reset($key);
        $audit->record('mailtekst_hersteld', self::userId($request), ['sjabloon' => $key]);

        return $this->view($texts);
    }

    public function preview(MailTemplateRequest $request, MailFrame $frame): JsonResponse
    {
        $template = $request->template();
        $values = MailTemplateCatalog::samples();
        $subject = MailTemplate::subject($request->string('subject')->toString(), $values);
        $html = $frame->wrap(MailTemplate::html(MailTemplate::paragraphs($request->string('body')->toString(), $values)));
        $token = Str::random(40);
        Cache::put('mail-layout-preview:'.self::userId($request).':'.$token, $html, self::PREVIEW_SECONDS);

        return new JsonResponse(['subject' => $subject, 'url' => '/api/admin/mail-layout/preview/'.$token, 'key' => $template['key']]);
    }

    private function view(MailTexts $texts): JsonResponse
    {
        $data = array_map(static function (array $template) use ($texts): array {
            $own = $texts->get($template['key']);

            return [
                'key' => $template['key'], 'group' => $template['group'], 'name' => $template['name'],
                'subject' => $own['subject'] ?? $template['subject'], 'body' => $own['body'] ?? $template['body'],
                'defaultSubject' => $template['subject'], 'defaultBody' => $template['body'],
                'custom' => $own !== null, 'required' => $template['required'],
                'fields' => array_map(static fn (string $field): array => ['name' => $field, 'explanation' => MailTemplateCatalog::FIELDS[$field][0] ?? ''], $template['fields']),
            ];
        }, MailTemplateCatalog::all());

        return (new JsonResponse(['data' => $data]))->header('Cache-Control', 'no-store');
    }

    private static function userId(Request $request): string
    {
        $id = $request->user()?->id;
        abort_if($id === null, 404);

        return (string) $id;
    }
}
