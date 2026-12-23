<?php

namespace App\Domains\WorkOrders\Http;

use App\Domains\WorkOrders\WorkOrderCosting;
use App\Domains\WorkOrders\WorkOrderData;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The lines of a nacalculatie as the screen has them: every line with its key and the actual quantity. A line that is
 * left out was not used. `revision` and `basis` are those the screen started from.
 *
 * @phpstan-import-type CostingLineInput from WorkOrderCosting
 */
final class CostingRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'revision' => [$this->routeIs('*.preview') ? 'sometimes' : 'required', 'integer', 'min:0'],
            'basis' => ['nullable', 'string', 'max:64'],
            // Per article that would come back to stock: whether that is right (false: the stock was corrected by hand already).
            'returns' => ['sometimes', 'array', 'max:2000'],
            'returns.*' => ['array:article_id,book'],
            'returns.*.article_id' => ['required', 'uuid', 'distinct'],
            'returns.*.book' => ['required', 'boolean'],
            'lines' => [$this->routeIs('*.finalize') ? 'sometimes' : 'present', 'array', 'max:2000'],
            'lines.*' => ['array:key,kind,article_id,description,unit,actual_hundredths,unit_cost_cents'],
            'lines.*.key' => ['required', 'string', 'max:700', 'distinct:strict'],
            'lines.*.kind' => ['required', 'string', Rule::in(WorkOrderCosting::KINDS)],
            'lines.*.article_id' => ['nullable', 'uuid'],
            'lines.*.description' => ['nullable', 'string', 'max:500'],
            'lines.*.unit' => ['nullable', 'string', 'max:20'],
            'lines.*.actual_hundredths' => ['required', 'integer', 'min:0', 'max:10000000'],
            'lines.*.unit_cost_cents' => ['nullable', 'integer', 'min:0', 'max:'.WorkOrderData::MAX_PRICE_CENTS],
        ];
    }

    public function basis(): ?string
    {
        return $this->filled('basis') ? $this->string('basis')->toString() : null;
    }

    /**
     * @return array<string, bool>
     */
    public function returns(): array
    {
        $returns = [];
        foreach (array_keys($this->array('returns')) as $index) {
            $returns[$this->string("returns.$index.article_id")->lower()->toString()] = $this->boolean("returns.$index.book");
        }

        return $returns;
    }

    /**
     * The lines, or null when they were not sent.
     *
     * @return list<CostingLineInput>|null
     */
    public function lines(): ?array
    {
        $lines = $this->input('lines');
        if (! is_array($lines)) {
            return null;
        }
        $clean = [];
        foreach (array_keys($lines) as $index) {
            $field = "lines.$index.";
            $line = [
                'key' => $this->string($field.'key')->toString(), 'kind' => $this->string($field.'kind')->toString(),
                'article_id' => $this->filled($field.'article_id') ? $this->string($field.'article_id')->toString() : null,
                'description' => $this->string($field.'description')->trim()->toString(), 'unit' => $this->string($field.'unit')->trim()->toString(),
                'actual_hundredths' => $this->integer($field.'actual_hundredths'),
            ];
            if ($this->has($field.'unit_cost_cents')) {
                $line['unit_cost_cents'] = $this->filled($field.'unit_cost_cents') ? $this->integer($field.'unit_cost_cents') : null;
            }
            $clean[] = $line;
        }

        return $clean;
    }
}
