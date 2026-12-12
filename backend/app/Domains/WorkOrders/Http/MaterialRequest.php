<?php

namespace App\Domains\WorkOrders\Http;

use App\Domains\WorkOrders\WorkLog;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Used material: an article (id or code) or a free description, a quantity in hundredths (negative = returned),
 * the date. The stock follows (WorkOrderStock::bookUsage).
 *
 * @phpstan-import-type MaterialInput from WorkLog
 */
final class MaterialRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'used_on' => ['required', 'date_format:Y-m-d'],
            'article_id' => ['nullable', 'uuid'],
            'code' => ['nullable', 'string', 'max:64'],
            'description' => ['nullable', 'string', 'max:300'],
            'unit' => ['nullable', 'string', 'max:20'],
            'quantity_hundredths' => ['required', 'integer', 'min:-10000000', 'max:10000000', 'not_in:0'],
            'note' => ['nullable', 'string', 'max:500'],
            'client_id' => ['nullable', 'string', 'max:64'],
            'user_id' => ['nullable', 'uuid'],
        ];
    }

    /**
     * @return MaterialInput
     */
    public function materialInput(): array
    {
        return [
            'used_on' => $this->string('used_on')->toString(),
            'article_id' => self::orNull($this->input('article_id')),
            'code' => $this->string('code')->trim()->toString(),
            'description' => $this->string('description')->trim()->toString(),
            'unit' => $this->string('unit')->trim()->toString(),
            'quantity_hundredths' => $this->integer('quantity_hundredths'),
            'note' => $this->string('note')->toString(),
            'client_id' => self::orNull($this->input('client_id')),
            'user_id' => self::orNull($this->input('user_id')),
        ];
    }

    private static function orNull(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
