<?php

namespace App\Domains\Settings\Http;

use App\Domains\Settings\Colors;
use App\Domains\Settings\DocumentLayout;
use App\Domains\Settings\SettingsText;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The whole document layout (Beheer > Documentopmaak). The logo is a PNG data address, checked on its content
 * (DocumentLayout::validLogo). The header colour carries white text in a band, so it needs a contrast of 4.5:1.
 */
final class DocumentLayoutRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'logoMode' => ['required', 'string', Rule::in(DocumentLayout::LOGO_MODES)],
            'logo' => ['nullable', 'string'],
            'logoPosition' => ['required', 'string', Rule::in(DocumentLayout::LOGO_POSITIONS)],
            'logoHeight' => ['required', 'integer', 'between:20,80'],
            'headerStyle' => ['required', 'string', Rule::in(DocumentLayout::HEADER_STYLES)],
            'headerColor' => ['nullable', 'string', 'max:20'],
            'accentColor' => ['nullable', 'string', 'max:20'],
            'font' => ['required', 'string', Rule::in(DocumentLayout::FONTS)],
            'showCompanyInHeader' => ['required', 'boolean'],
            'footerCompanyInfo' => ['required', 'boolean'],
            'footerText' => ['nullable', 'string', 'max:'.DocumentLayout::FOOTER_MAX],
            'pageNumbers' => ['required', 'boolean'],
            'companyEmail' => ['nullable', 'string', 'email:rfc', 'max:'.DocumentLayout::COMPANY_FIELDS['companyEmail'][0]],
            ...array_map(static fn (array $field): array => ['nullable', 'string', 'max:'.$field[0]], array_diff_key(DocumentLayout::COMPANY_FIELDS, ['companyEmail' => true])),
        ];
    }

    /** Handel or Installatie (query `kind`); without a kind Handel, the layout every document had before (ADR 0175). */
    public function kind(): string
    {
        return ShowDocumentLayoutController::kind($this);
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'logoMode' => 'logo', 'logoPosition' => 'positie', 'logoHeight' => 'hoogte van het logo', 'headerStyle' => 'kop',
            'headerColor' => 'kopkleur', 'accentColor' => 'accentkleur', 'font' => 'lettertype', 'footerText' => 'voettekst',
            'showCompanyInHeader' => 'bedrijfsgegevens in de kop', 'footerCompanyInfo' => 'bedrijfsgegevens in de voet', 'pageNumbers' => 'paginanummers',
            'companyName' => 'naam', 'companyWebsite' => 'website', 'companyEmail' => 'e-mailadres', 'companyPhone' => 'telefoon',
            'companyAddress' => 'adres', 'companyIban' => 'IBAN',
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
                $errors->add('logo', SettingsText::get('logo_invalid'));
            }
            if ($this->input('logoMode') === 'custom' && $logo === '' && ! $errors->has('logo')) {
                $errors->add('logo', SettingsText::get('logo_missing'));
            }
            foreach (['headerColor', 'accentColor'] as $field) {
                $color = $this->text($field);
                if ($color !== '' && ! $errors->has($field) && Colors::hex($color) === null) {
                    $errors->add($field, SettingsText::get('color'));
                }
            }
            $header = Colors::hex($this->text('headerColor'));
            if ($header !== null && ! $errors->has('headerColor') && Colors::contrast($header, Colors::WHITE) < 4.5) {
                $errors->add('headerColor', SettingsText::get('header_too_light'));
            }
            // Customers pay to this account, so it takes the same right as the payment details of the invoices. The
            // sample PDF stores nothing and stays open.
            $user = $this->user();
            if ($this->isMethod('PUT') && $this->ibanChanges() && ! ($user instanceof User && $user->hasRight('facturen.volledig'))) {
                $errors->add('companyIban', SettingsText::get('iban_right'));
            }
        }];
    }

    /**
     * The layout as it is stored. A logo only counts with the choice "eigen logo".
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
            'accentColor' => Colors::hex($this->text('accentColor')) ?? '',
            'font' => $this->text('font'),
            'showCompanyInHeader' => $this->boolean('showCompanyInHeader'),
            'footerCompanyInfo' => $this->boolean('footerCompanyInfo'),
            'footerText' => trim(str_replace("\r", '', $this->text('footerText'))),
            'pageNumbers' => $this->boolean('pageNumbers'),
            ...array_map(fn (string $field): string => trim(str_replace("\r", '', $this->text($field))), array_combine(array_keys(DocumentLayout::COMPANY_FIELDS), array_keys(DocumentLayout::COMPANY_FIELDS))),
        ];
    }

    /** Whether the IBAN of this kind is another one than what is stored now. */
    public function ibanChanges(): bool
    {
        return trim($this->text('companyIban')) !== app(DocumentLayout::class)->get($this->kind())['companyIban'];
    }

    private function text(string $field): string
    {
        $value = $this->input($field);

        return is_string($value) ? $value : '';
    }
}
