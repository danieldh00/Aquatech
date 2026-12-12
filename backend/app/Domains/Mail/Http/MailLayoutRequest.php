<?php

namespace App\Domains\Mail\Http;

use App\Domains\Mail\MailLayout;
use App\Domains\Settings\Colors;
use App\Domains\Settings\DocumentLayout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The mail layout as the screen saves, previews and tests it (ADR 0113). The logo is a PNG data address, checked on its
 * content; the header carries white text, so it needs a contrast of 4.5:1 with white, the button 3:1.
 */
final class MailLayoutRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'logoMode' => ['required', 'string', Rule::in(MailLayout::LOGO_MODES)],
            'logo' => ['nullable', 'string'],
            'logoPosition' => ['required', 'string', Rule::in(MailLayout::LOGO_POSITIONS)],
            'logoHeight' => ['required', 'integer', 'between:20,80'],
            'headerStyle' => ['required', 'string', Rule::in(MailLayout::HEADER_STYLES)],
            'headerColor' => ['nullable', 'string', 'max:20'],
            'buttonColor' => ['nullable', 'string', 'max:20'],
            'accentColor' => ['nullable', 'string', 'max:20'],
            'showCompanyInFooter' => ['required', 'boolean'],
            'footerText' => ['nullable', 'string', 'max:'.MailLayout::FOOTER_MAX],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'logoMode' => 'logo', 'logoPosition' => 'positie', 'logoHeight' => 'hoogte van het logo', 'headerStyle' => 'kop',
            'headerColor' => 'kopkleur', 'buttonColor' => 'knopkleur', 'accentColor' => 'accentkleur',
            'showCompanyInFooter' => 'bedrijfsgegevens in de voet', 'footerText' => 'voettekst',
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $errors = $validator->errors();
            $logo = $this->text('logo');
            if ($logo !== '' && ! $errors->has('logo') && ! DocumentLayout::validLogo($logo)) {
                $errors->add('logo', 'Het logo moet een PNG zijn van hoogstens 300 kB en 2400 pixels per zijde.');
            }
            if ($this->input('logoMode') === 'custom' && $logo === '' && ! $errors->has('logo')) {
                $errors->add('logo', 'Kies een logo (PNG) of een andere keuze voor het logo.');
            }
            foreach (['headerColor' => 'De kopkleur', 'buttonColor' => 'De knopkleur', 'accentColor' => 'De accentkleur'] as $field => $label) {
                $color = $this->text($field);
                if ($color === '' || $errors->has($field)) {
                    continue;
                }
                $hex = Colors::hex($color);
                if ($hex === null) {
                    $errors->add($field, $label.': geef een kleur als #rrggbb.');
                } elseif (isset(MailLayout::MIN_CONTRAST[$field]) && Colors::contrast($hex, Colors::WHITE) < MailLayout::MIN_CONTRAST[$field]) {
                    $errors->add($field, $label.' is te licht: witte tekst moet er goed op leesbaar blijven.');
                }
            }
        }];
    }

    /**
     * The validated layout in its stored form.
     *
     * @return array<string, bool|int|string>
     */
    public function layout(): array
    {
        $mode = $this->text('logoMode');

        return [
            'logoMode' => $mode,
            'logo' => $mode === 'custom' ? $this->text('logo') : '',
            'logoPosition' => $this->text('logoPosition'),
            'logoHeight' => $this->integer('logoHeight'),
            'headerStyle' => $this->text('headerStyle'),
            'headerColor' => Colors::hex($this->text('headerColor')) ?? '',
            'buttonColor' => Colors::hex($this->text('buttonColor')) ?? '',
            'accentColor' => Colors::hex($this->text('accentColor')) ?? '',
            'showCompanyInFooter' => $this->boolean('showCompanyInFooter'),
            'footerText' => $this->text('footerText'),
        ];
    }

    private function text(string $field): string
    {
        $value = $this->input($field);

        return is_string($value) ? $value : '';
    }
}
