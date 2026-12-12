<?php

namespace App\Domains\Stock\Freight\Http;

use App\Domains\Stock\Freight\FreightInvoices;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A freight invoice on chosen receipts: amount in cents excluding VAT, carrier, number (required when booking), date
 * (empty = today) and note. For an invoice on a purchase order the receipts come from the order (`layer_ids` absent).
 *
 * @phpstan-import-type InvoiceInput from FreightInvoices
 */
final class FreightInvoiceRequest extends FormRequest
{
    /** At most ten million euro, as in the old application. */
    public const int MAX_CENTS = 1_000_000_000;

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $booking = $this->routeIs('stock.freight.invoices.store', 'purchasing.orders.freight-invoices.store');
        $withLayers = ! $this->routeIs('purchasing.orders.freight-invoices.store');

        return [
            'amount_cents' => ['required', 'integer', 'min:1', 'max:'.self::MAX_CENTS],
            'carrier' => ['nullable', 'string', 'max:80'],
            'invoice_number' => [$booking ? 'required' : 'nullable', 'string', 'max:60'],
            'invoice_date' => ['nullable', 'date_format:Y-m-d'],
            'note' => ['nullable', 'string', 'max:200'],
            'layer_ids' => $withLayers ? ['required', 'array', 'min:1', 'max:'.FreightInvoices::MAX_LAYERS] : ['missing'],
            'layer_ids.*' => ['uuid'],
        ];
    }

    /**
     * @param  list<string>|null  $layerIds  the receipts when they do not come from the request
     * @return InvoiceInput
     */
    public function invoice(?array $layerIds = null): array
    {
        $date = $this->string('invoice_date')->toString();
        $ids = [];
        foreach ((array) $this->input('layer_ids', []) as $id) {
            if (is_string($id)) {
                $ids[] = strtolower($id);
            }
        }

        return [
            'amount_cents' => $this->integer('amount_cents'),
            'carrier' => $this->string('carrier')->trim()->toString(),
            'invoice_number' => $this->string('invoice_number')->trim()->toString(),
            'invoice_date' => $date === '' ? now('Europe/Amsterdam')->toDateString() : $date,
            'note' => $this->string('note')->trim()->toString(),
            'layer_ids' => $layerIds ?? array_values(array_unique($ids)),
        ];
    }
}
