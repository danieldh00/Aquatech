<?php

namespace App\Domains\Mail\Http;

use App\Domains\Mail\MailTemplateCatalog;
use App\Domains\Mail\MailTexts;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * The own text of one mail template (Beheer > Mail-opmaak): a subject and a body that only use the {fields} the mail
 * fills in, and keep the fields without which the mail is useless (a link the customer has to click).
 */
final class MailTemplateRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'subject' => ['required', 'string', 'max:'.MailTexts::SUBJECT_MAX],
            'body' => ['required', 'string', 'max:'.MailTexts::BODY_MAX],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['subject' => 'onderwerp', 'body' => 'tekst'];
    }

    /**
     * The template this request is about (404 for an unknown key).
     *
     * @return array{key: string, group: string, name: string, subject: string, body: string, fields: list<string>, required: list<string>}
     */
    public function template(): array
    {
        $template = MailTemplateCatalog::find((string) $this->route('key'));
        abort_if($template === null, 404);

        return $template;
    }

    /**
     * @return list<\Closure>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $template = $this->template();
            $subject = $this->string('subject')->toString();
            $body = $this->string('body')->toString();
            preg_match_all('/\{([A-Za-z_]+)\}/', $subject."\n".$body, $used);
            $unknown = array_values(array_diff(array_unique($used[1]), $template['fields']));
            if ($unknown !== []) {
                $validator->errors()->add('body', 'Onbekend veld: '.implode(', ', array_map(static fn (string $field): string => '{'.$field.'}', $unknown)).'. Gebruik alleen de velden onder het tekstvak.');
            }
            foreach ($template['required'] as $field) {
                if (! str_contains($body, '{'.$field.'}')) {
                    $validator->errors()->add('body', 'De tekst moet {'.$field.'} bevatten, anders werkt de mail niet.');
                }
            }
        }];
    }
}
