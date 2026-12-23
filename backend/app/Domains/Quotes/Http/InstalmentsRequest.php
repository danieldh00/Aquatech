<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Quotes\Instalments\PaymentSchedules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The payment moments of an accepted quote; a row that exists keeps its id.
 *
 * @phpstan-import-type Row from PaymentSchedules
 */
final class InstalmentsRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'schedule' => ['nullable', 'string', 'max:80'],
            'method' => ['required', Rule::in(PaymentSchedules::METHODS)],
            ...PaymentPlanRules::rows('rows', 'required', ['id']),
            'rows.*.id' => ['nullable', 'uuid'],
        ];
    }

    public function schedule(): ?string
    {
        $name = trim($this->string('schedule')->value());

        return $name === '' ? null : $name;
    }

    /**
     * @return list<array{id: string|null, row: Row}>
     */
    public function rows(): array
    {
        $out = [];
        foreach ($this->array('rows') as $raw) {
            $row = PaymentSchedules::rows([$raw])[0] ?? null;
            if ($row !== null) {
                $id = is_array($raw) ? $raw['id'] ?? null : null;
                $out[] = ['id' => is_string($id) ? $id : null, 'row' => $row];
            }
        }

        return $out;
    }
}
