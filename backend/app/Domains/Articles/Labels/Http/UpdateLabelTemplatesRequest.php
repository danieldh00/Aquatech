<?php

namespace App\Domains\Articles\Labels\Http;

use App\Domains\Articles\Labels\LabelTemplates;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * New label templates: the list replaces the old one (one to ten templates).
 */
final class UpdateLabelTemplatesRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'templates' => ['required', 'array', 'min:1', 'max:'.LabelTemplates::MAX_TEMPLATES],
            'templates.*' => ['array:key,name,width_mm,height_mm,barcode,show_name,show_code,show_price,price'],
            'templates.*.key' => ['nullable', 'string', 'max:40'],
            'templates.*.name' => ['required', 'string', 'max:60'],
            'templates.*.width_mm' => ['required', 'numeric', 'min:'.LabelTemplates::MIN_MM, 'max:'.LabelTemplates::MAX_MM],
            'templates.*.height_mm' => ['required', 'numeric', 'min:'.LabelTemplates::MIN_MM, 'max:'.LabelTemplates::MAX_MM],
            'templates.*.barcode' => ['required', 'string', Rule::in(LabelTemplates::BARCODES)],
            'templates.*.show_name' => ['required', 'boolean'],
            'templates.*.show_code' => ['required', 'boolean'],
            'templates.*.show_price' => ['required', 'boolean'],
            'templates.*.price' => ['required', 'string', Rule::in(['incl', 'excl'])],
            'default_key' => ['nullable', 'string', 'max:40'],
            'default_index' => ['nullable', 'integer', 'min:0', 'max:'.(LabelTemplates::MAX_TEMPLATES - 1)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'templates.*.width_mm.min' => 'Een etiket is minstens '.LabelTemplates::MIN_MM.' mm breed.',
            'templates.*.width_mm.max' => 'Een etiket is hoogstens '.LabelTemplates::MAX_MM.' mm breed.',
            'templates.*.height_mm.min' => 'Een etiket is minstens '.LabelTemplates::MIN_MM.' mm hoog.',
            'templates.*.height_mm.max' => 'Een etiket is hoogstens '.LabelTemplates::MAX_MM.' mm hoog.',
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $names = [];
                foreach ($this->array('templates') as $template) {
                    $name = is_array($template) && is_string($template['name'] ?? null) ? mb_strtolower(trim($template['name'])) : '';
                    if ($name !== '' && in_array($name, $names, true)) {
                        $validator->errors()->add('templates', 'Een naam komt twee keer voor.');

                        return;
                    }
                    $names[] = $name;
                }
            },
        ];
    }
}
