<?php

namespace App\Domains\Webshop\Http\Orders;

use App\Domains\Webshop\Orders\ManualOrders;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\ShopPricer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The lines, customer and delivery of a sales order entered by hand (TAK-0040): what the price preview needs. An article
 * line is a code and a quantity (with an optional price of its own); a free text line has a name, a price and a VAT rate.
 *
 * @phpstan-import-type EntryInput from ManualOrders
 */
class PriceManualOrderRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return self::entryRules();
    }

    /**
     * @return array<string, list<mixed>>
     */
    public static function entryRules(): array
    {
        return [
            'customer_id' => ['required', 'uuid'],
            'shipping_method' => ['required', 'string', Rule::in(WebOrder::SHIPPING_METHODS)],
            'shipping_excl_cents' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'vat_shift' => ['sometimes', 'boolean'],
            'lines' => ['required', 'array', 'min:1', 'max:'.ShopPricer::MAX_LINES],
            'lines.*' => ['array:code,name,qty,unit_excl_cents,vat_rate'],
            'lines.*.code' => ['nullable', 'string', 'max:60', 'distinct:ignore_case'],
            'lines.*.name' => ['required_without:lines.*.code', 'nullable', 'string', 'max:200'],
            'lines.*.qty' => ['required', 'integer', 'min:1', 'max:'.ShopPricer::MAX_QTY],
            'lines.*.unit_excl_cents' => ['required_without:lines.*.code', 'nullable', 'integer', 'min:0', 'max:100000000'],
            'lines.*.vat_rate' => ['required_without:lines.*.code', 'nullable', 'integer', Rule::in([0, 9, 21])],
        ];
    }

    /**
     * @return EntryInput
     */
    public function entry(): array
    {
        $lines = [];
        foreach ($this->array('lines') as $line) {
            $line = is_array($line) ? $line : [];
            $code = isset($line['code']) && is_string($line['code']) && trim($line['code']) !== '' ? trim($line['code']) : null;
            $lines[] = [
                'code' => $code,
                'name' => isset($line['name']) && is_string($line['name']) ? $line['name'] : null,
                'qty' => is_numeric($line['qty'] ?? null) ? (int) $line['qty'] : 1,
                'unit_excl_cents' => is_numeric($line['unit_excl_cents'] ?? null) ? (int) $line['unit_excl_cents'] : null,
                'vat_rate' => is_numeric($line['vat_rate'] ?? null) ? (int) $line['vat_rate'] : null,
            ];
        }

        return [
            'customer_id' => $this->string('customer_id')->toString(),
            'shipping_method' => $this->string('shipping_method')->toString(),
            'shipping_excl_cents' => $this->integer('shipping_excl_cents'),
            'vat_shift' => $this->boolean('vat_shift'),
            'lines' => $lines,
        ];
    }
}
