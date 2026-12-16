<?php

namespace App\Domains\Webshop\Http\Accounts;

use App\Domains\Webshop\ShopPricer;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A project list to save or change (TAK-0044): name, note and lines. On a change every field is optional.
 */
final class ProjectListRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'name' => [$required, 'string', 'min:1', 'max:120'],
            'note' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'lines' => [$required, 'array', 'min:1', 'max:'.ShopPricer::MAX_LINES],
            'lines.*' => ['array:code,qty'],
            'lines.*.code' => ['required', 'string', 'max:60'],
            'lines.*.qty' => ['required', 'integer', 'min:1', 'max:'.ShopPricer::MAX_QTY],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['name' => 'naam', 'note' => 'notitie', 'lines' => 'regels', 'lines.*.code' => 'artikelcode', 'lines.*.qty' => 'aantal'];
    }

    /**
     * What was sent, as the service takes it: the name trimmed, an empty note as null, the lines as code and quantity.
     *
     * @return array{name?: string, note?: string|null, lines?: list<array{code: string, qty: int}>}
     */
    public function changes(): array
    {
        $out = [];
        if ($this->has('name')) {
            $name = $this->validated('name');
            $out['name'] = is_string($name) ? trim($name) : '';
        }
        if ($this->has('note')) {
            $note = $this->validated('note');
            $out['note'] = is_string($note) && trim($note) !== '' ? trim($note) : null;
        }
        if ($this->has('lines')) {
            $lines = [];
            foreach ((array) $this->validated('lines', []) as $line) {
                if (is_array($line) && is_string($line['code'] ?? null) && is_numeric($line['qty'] ?? null)) {
                    // Codes are kept the way the pricer reads them: trimmed and upper case.
                    $lines[] = ['code' => mb_strtoupper(trim($line['code'])), 'qty' => (int) $line['qty']];
                }
            }
            $out['lines'] = $lines;
        }

        return $out;
    }
}
