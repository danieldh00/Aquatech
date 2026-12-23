<?php

namespace App\Domains\Mail\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Mail\MailFrame;
use App\Domains\Mail\MailPreviewStore;
use App\Domains\Mail\MailTemplate;
use App\Domains\Mail\MailTemplateCatalog;
use App\Domains\Mail\MailTexts;
use App\Domains\Settings\CompanyProfile;
use App\Domains\Settings\DocumentLayout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Beheer > Mail-opmaak > Mailteksten (right `beheer`): list every editable mail text, save or reset one, and draw a
 * preview of a text that is not saved yet in the layout of the organisation. The preview page is the same one the
 * layout preview uses (MailLayoutController::previewPage).
 */
final class MailTemplateController
{
    public function index(MailTexts $texts): JsonResponse
    {
        return $this->view($texts);
    }

    public function update(MailTemplateRequest $request, MailTexts $texts, AuditLog $audit): JsonResponse
    {
        $template = $request->template();
        $text = $request->text();
        // A part that equals the default is no own text: it keeps following the default (for Installatie the text of Handel).
        $subject = $text['subject'] === $template['subject'] ? '' : $text['subject'];
        $body = $text['body'] === $template['body'] ? '' : $text['body'];
        $subject.$body === '' ? $texts->reset($template['key']) : $texts->save($template['key'], $subject, $body);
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

    public function preview(MailTemplateRequest $request, MailFrame $frame, CompanyProfile $company): JsonResponse
    {
        $template = $request->template();
        $text = $request->text();
        $values = MailTemplateCatalog::samples($template['key']);
        if ($template['kind'] !== null) {
            $values['bedrijf'] = $company->get($template['kind'])['name'];
        }
        $subject = MailTemplate::subject($text['subject'], $values);
        // The logo is embedded: the preview page may load nothing from an address (its policy allows only data: images).
        $html = $frame->render(MailTemplate::html(MailTemplate::paragraphs($text['body'], $values)), kind: $template['kind']);
        $token = Str::random(40);
        MailPreviewStore::put(self::userId($request), $token, $html);

        return new JsonResponse(['subject' => $subject, 'url' => '/api/admin/mail-layout/preview/'.$token, 'key' => $template['key']]);
    }

    private function view(MailTexts $texts): JsonResponse
    {
        $data = array_map(static function (array $template) use ($texts): array {
            $own = $texts->get($template['key']);
            $text = MailTexts::fill($own ?? ['subject' => '', 'body' => ''], $template);

            return [
                'key' => $template['key'], 'base' => $template['base'], 'variant' => $template['variant'], 'followsHandel' => $template['kind'] === DocumentLayout::INSTALLATION, 'group' => $template['group'], 'name' => $template['name'],
                'subject' => $text['subject'], 'body' => $text['body'],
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
