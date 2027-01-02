<?php

namespace App\Domains\Purchasing;

use Illuminate\Support\Str;

/**
 * Reading one price list row (ADR 0035, split out of PriceListImport, Melding: TAK-0308): which column holds which
 * field, and the numbers of a row (net price wins, else gross minus the discount).
 */
final class PriceListColumns
{
    private const string MANUFACTURER_CODE = 'fabrikantcode';

    /**
     * Whether the list has a column with the code of the manufacturer (Melding: TAK-0676).
     *
     * @param  list<string>  $headers
     */
    public static function hasManufacturerCode(array $headers): bool
    {
        return in_array(self::MANUFACTURER_CODE, array_map(self::normalize(...), $headers), true);
    }

    /**
     * Field to column number: the given choice, else the remembered choice of this supplier (when it still fits), else
     * recognition on the headers.
     *
     * @param  list<string>  $headers
     * @param  array<string, string>|null  $mapping
     * @return array<string, int>
     */
    public static function find(string $supplierId, array $headers, ?array $mapping): array
    {
        $normalized = array_map(fn (string $header): string => self::normalize($header), $headers);
        $lookup = function (array $choice) use ($normalized): array {
            $columns = [];
            foreach ($choice as $field => $header) {
                if (! is_string($field) || ! isset(PriceListImport::FIELDS[$field]) || ! is_string($header) || $header === '') {
                    continue;
                }
                // Also not when it was recognised as such before: the code of the manufacturer is never the one of the supplier.
                if ($field === 'supplier_sku' && self::normalize($header) === self::MANUFACTURER_CODE) {
                    continue;
                }
                $index = array_search(self::normalize($header), $normalized, true);
                if (is_int($index)) {
                    $columns[$field] = $index;
                }
            }

            return $columns;
        };
        if ($mapping !== null) {
            return $lookup($mapping);
        }
        $remembered = SupplierPriceList::query()->select(['id', 'mapping', 'created_at'])->where('supplier_id', $supplierId)->latest()->first();
        if ($remembered !== null) {
            $known = $lookup($remembered->mapping);
            if ((isset($known['supplier_sku']) || isset($known['ean']) || isset($known['code'])) && (isset($known['gross_price']) || isset($known['cost_price']))) {
                // A choice without the code of the supplier does not hide a column that carries its name now.
                $code = self::recognise($normalized)['supplier_sku'] ?? null;

                return isset($known['supplier_sku']) || $code === null || in_array($code, $known, true) ? $known : [...$known, 'supplier_sku' => $code];
            }
        }

        return self::recognise($normalized);
    }

    /**
     * The fields found by the names of their columns.
     *
     * @param  list<string>  $normalized
     * @return array<string, int>
     */
    private static function recognise(array $normalized): array
    {
        $columns = [];
        foreach (PriceListImport::FIELDS as $field => $definition) {
            $names = [self::normalize($definition['label']), ...$definition['aliases']];
            foreach ($normalized as $index => $header) {
                if (in_array($header, $names, true) && ! in_array($index, $columns, true)) {
                    $columns[$field] = $index;
                    break;
                }
            }
        }

        return $columns;
    }

    /**
     * The numbers of a row: net price wins, else gross minus the discount. A price typed as text with one point and
     * three digits ("1.250") can mean both 1250 and 1,25, so that row is refused instead of guessed (TAK-0522).
     *
     * @param  bool  $grossIsText  the gross price is a text cell, not a number of Excel
     * @param  bool  $netIsText  the same for the net price
     * @return array{price: int, gross: int|null, discount: string|null, order_qty: int|null, lead_days: int|null, problems: list<string>}
     */
    public static function numbers(string $grossText, string $netText, string $orderText, string $leadText, int $discountBasisPoints, bool $grossIsText = false, bool $netIsText = false): array
    {
        $problems = [];
        $gross = $grossText === '' ? null : Money::parseCents($grossText);
        $net = $netText === '' ? null : Money::parseCents($netText);
        if ($gross === false) {
            $problems[] = PurchasingText::get('price_list.bad_gross');
        }
        if ($net === false) {
            $problems[] = PurchasingText::get('price_list.bad_net');
        }
        foreach ([[$grossText, $grossIsText], [$netText, $netIsText]] as [$text, $isText]) {
            if ($isText && preg_match('/^[€\s\x{A0}]*([1-9]\d{0,2})\.(\d{3})\s*$/u', $text, $parts) === 1) {
                $problems[] = PurchasingText::get('price_list.ambiguous_price', ['value' => $text, 'whole' => $parts[1].$parts[2]]);
            }
        }
        if ($gross === null && $net === null) {
            $problems[] = PurchasingText::get('price_list.no_price');
        }
        // A price of zero would set the sale price to zero as well (price factor), so it is refused, never applied.
        if ((is_int($gross) && $gross <= 0) || (is_int($net) && $net <= 0)) {
            $problems[] = PurchasingText::get('price_list.zero_price');
        }
        $orderQty = $orderText === '' ? null : (ctype_digit($orderText) && (int) $orderText > 0 && (int) $orderText <= 1_000_000 ? (int) $orderText : false);
        if ($orderQty === false) {
            $problems[] = PurchasingText::get('price_list.bad_order_qty');
        }
        $leadDays = $leadText === '' ? null : (ctype_digit($leadText) && (int) $leadText <= 365 ? (int) $leadText : false);
        if ($leadDays === false) {
            $problems[] = PurchasingText::get('price_list.bad_lead_days');
        }
        if ($problems !== [] || $orderQty === false || $leadDays === false) {
            return ['price' => 0, 'gross' => null, 'discount' => null, 'order_qty' => null, 'lead_days' => null, 'problems' => $problems];
        }
        if ($net !== null) {
            // A net price above the gross price is no discount; the row then carries only the net price.
            $discount = $gross !== null && $gross >= $net ? number_format(100 * (1 - $net / $gross), 2, '.', '') : null;

            return ['price' => $net, 'gross' => $gross, 'discount' => $discount, 'order_qty' => $orderQty, 'lead_days' => $leadDays, 'problems' => []];
        }
        $gross ??= 0;
        $price = Money::share($gross, 10000 - $discountBasisPoints, 10000);
        if ($price <= 0) {
            return ['price' => 0, 'gross' => null, 'discount' => null, 'order_qty' => null, 'lead_days' => null, 'problems' => [PurchasingText::get('price_list.zero_price')]];
        }

        return [
            'price' => $price,
            'gross' => $gross,
            'discount' => number_format($discountBasisPoints / 100, 2, '.', ''),
            'order_qty' => $orderQty,
            'lead_days' => $leadDays,
            'problems' => [],
        ];
    }

    private static function normalize(string $header): string
    {
        return preg_replace('/[^a-z0-9]/', '', Str::lower(Str::ascii($header))) ?? '';
    }
}
