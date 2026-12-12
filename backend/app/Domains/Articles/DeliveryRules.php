<?php

namespace App\Domains\Articles;

/**
 * Delivery rules of an article (ADR 0093): which delivery methods are allowed from which quantity, as in the old app
 * (hub/backend/src/webshop/delivery-rules.js). Quantities are in the base unit; a rule without max_qty has no upper
 * limit. Pickup is outside the rules: it is always possible.
 *
 * @phpstan-type DeliveryRule array{method: string, min_qty: int, max_qty: int|null}
 */
final class DeliveryRules
{
    /** The methods with rules, from light to heavy (the order decides which method may replace another). */
    public const array METHODS = ['dpd', 'eigen', 'pallet'];

    /** At most this many rules per article or category. */
    public const int MAX_RULES = 12;

    /** Highest quantity in a rule. */
    public const int MAX_QTY = 1_000_000;

    /** Longest own lead time in days. */
    public const int MAX_LEAD_DAYS = 365;

    /**
     * Validation rules for a list of rules under this field name.
     *
     * @return array<string, list<mixed>>
     */
    public static function validation(string $field): array
    {
        return [
            $field => ['present', 'array', 'max:'.self::MAX_RULES],
            $field.'.*' => ['array:method,min_qty,max_qty'],
            $field.'.*.method' => ['required', 'string', 'in:'.implode(',', self::METHODS)],
            $field.'.*.min_qty' => ['required', 'integer', 'min:1', 'max:'.self::MAX_QTY],
            $field.'.*.max_qty' => ['present', 'nullable', 'integer', 'gte:'.$field.'.*.min_qty', 'max:'.self::MAX_QTY],
        ];
    }

    /**
     * A clean list of rules from any input (validated input, a JSON column, the old app with minQty/maxQty): unknown
     * methods and impossible quantities are left out, at most MAX_RULES.
     *
     * @return list<DeliveryRule>
     */
    public static function clean(mixed $raw): array
    {
        if (is_string($raw)) {
            $raw = json_decode($raw, true);
        }
        if (! is_array($raw)) {
            return [];
        }
        $rules = [];
        foreach ($raw as $entry) {
            if (! is_array($entry) || ! in_array($entry['method'] ?? null, self::METHODS, true)) {
                continue;
            }
            $minRaw = $entry['min_qty'] ?? $entry['minQty'] ?? null;
            $maxRaw = $entry['max_qty'] ?? $entry['maxQty'] ?? null;
            $min = $minRaw === null || $minRaw === '' ? 1 : self::whole($minRaw);
            $max = $maxRaw === null || $maxRaw === '' ? null : self::whole($maxRaw);
            if ($min === null || ($maxRaw !== null && $maxRaw !== '' && $max === null)) {
                continue;
            }
            if ($min < 1 || $min > self::MAX_QTY || ($max !== null && ($max < $min || $max > self::MAX_QTY))) {
                continue;
            }
            $rules[] = ['method' => (string) $entry['method'], 'min_qty' => $min, 'max_qty' => $max];
            if (count($rules) >= self::MAX_RULES) {
                break;
            }
        }

        return $rules;
    }

    /** A whole number, or null when the value is not one (a fraction, text or a negative number). */
    private static function whole(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_float($value) && floor($value) === $value) {
            return (int) $value;
        }
        if (is_string($value) && preg_match('/^\d{1,9}$/', trim($value)) === 1) {
            return (int) trim($value);
        }

        return null;
    }
}
