<?php

namespace App\Domains\Webshop\Http\Accounts;

use App\Domains\Webshop\ShopPricer;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The cart a business customer asks a quote for (ADR 0094): article code (or CODE@PACK) and quantity per line.
 */
final class QuoteRequestRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'lines' => ['required', 'array', 'min:1', 'max:'.ShopPricer::MAX_LINES],
            'lines.*' => ['array:code,qty'],
            'lines.*.code' => ['required', 'string', 'max:60'],
            'lines.*.qty' => ['required', 'integer', 'min:1', 'max:'.ShopPricer::MAX_QTY],
            'project' => ['sometimes', 'nullable', 'array:name,wish_date,address,contact_name,contact_phone,remark,ofa_number,project_list_id'],
            'project.name' => ['nullable', 'string', 'max:120'],
            'project.wish_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'project.address' => ['nullable', 'string', 'max:300'],
            'project.contact_name' => ['nullable', 'string', 'max:120'],
            'project.contact_phone' => ['nullable', 'string', 'max:40'],
            'project.remark' => ['nullable', 'string', 'max:600'],
            'project.ofa_number' => ['nullable', 'string', 'max:120'],
            'project.project_list_id' => ['nullable', 'uuid'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['lines' => 'regels', 'lines.*.code' => 'artikelcode', 'lines.*.qty' => 'aantal', 'project.name' => 'projectnaam', 'project.wish_date' => 'gewenste leverdatum', 'project.address' => 'leveradres', 'project.contact_name' => 'contactpersoon', 'project.contact_phone' => 'telefoon', 'project.remark' => 'opmerking', 'project.ofa_number' => 'OFA-aanvraagnummer'];
    }

    /**
     * The optional project data of the request.
     *
     * @return array<string, string|null>
     */
    public function project(): array
    {
        $project = [];
        foreach ((array) $this->validated('project', []) as $key => $value) {
            $project[(string) $key] = is_string($value) ? $value : null;
        }

        return $project;
    }

    /**
     * @return list<array{code: string, qty: int}>
     */
    public function lines(): array
    {
        $lines = [];
        foreach ((array) $this->validated('lines', []) as $line) {
            if (is_array($line) && is_string($line['code'] ?? null) && is_numeric($line['qty'] ?? null)) {
                $lines[] = ['code' => $line['code'], 'qty' => (int) $line['qty']];
            }
        }

        return $lines;
    }
}
