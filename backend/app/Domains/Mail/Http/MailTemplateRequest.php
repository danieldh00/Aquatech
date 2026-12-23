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
            // Left empty: the default text applies (Melding: TAK-0408).
            'subject' => ['present', 'nullable', 'string', 'max:'.MailTexts::SUBJECT_MAX],
            'body' => ['present', 'nullable', 'string', 'max:'.MailTexts::BODY_MAX],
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
     * @return array{key: string, base: string, variant: string|null, kind: string|null, group: string, name: string, subject: string, body: string, fields: list<string>, required: list<string>}
     */
    public function template(): array
    {
        $template = MailTemplateCatalog::find((string) $this->route('key'));
        abort_if($template === null, 404);

        return $template;
    }

    /**
     * The text as typed; an empty part is the default of the template.
     *
     * @return array{subject: string, body: string}
     */
    public function text(): array
    {
        $template = $this->template();
        $subject = trim($this->string('subject')->toString());
        $body = trim(str_replace("\r", '', $this->string('body')->toString()));

        return ['subject' => $subject !== '' ? $subject : $template['subject'], 'body' => $body !== '' ? $body : $template['body']];
    }

    /**
     * @return list<\Closure>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $template = $this->template();
            ['subject' => $subject, 'body' => $body] = $this->text();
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
