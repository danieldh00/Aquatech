<?php

namespace App\Domains\Webshop\Http\Orders;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Changes of an existing order (TAK-0041): add an article, change a quantity or remove a line. Staff may override the
 * unit price of an added line; the checkbox decides whether the updated confirmation is mailed to the customer.
 */
final class ChangeOrderRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'changes' => ['required', 'array', 'min:1', 'max:50'],
            'changes.*.op' => ['required', 'string', Rule::in(['add', 'qty', 'remove'])],
            'changes.*.line_id' => ['required_if:changes.*.op,qty,remove', 'nullable', 'uuid'],
            'changes.*.code' => ['required_if:changes.*.op,add', 'nullable', 'string', 'max:80'],
            'changes.*.qty' => ['required_if:changes.*.op,add,qty', 'nullable', 'integer', 'min:1', 'max:99999'],
            'changes.*.unit_excl_cents' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'send_confirmation' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return list<array{op: string, line_id?: string, code?: string, qty?: int, unit_excl_cents?: int|null}>
     */
    public function ops(): array
    {
        $ops = [];
        foreach ($this->array('changes') as $change) {
            if (! is_array($change)) {
                continue;
            }
            $op = ['op' => is_string($change['op'] ?? null) ? $change['op'] : ''];
            if (is_string($change['line_id'] ?? null)) {
                $op['line_id'] = $change['line_id'];
            }
            if (is_string($change['code'] ?? null)) {
                $op['code'] = $change['code'];
            }
            if (is_numeric($change['qty'] ?? null)) {
                $op['qty'] = (int) $change['qty'];
            }
            if (is_numeric($change['unit_excl_cents'] ?? null)) {
                $op['unit_excl_cents'] = (int) $change['unit_excl_cents'];
            }
            $ops[] = $op;
        }

        return $ops;
    }
}
