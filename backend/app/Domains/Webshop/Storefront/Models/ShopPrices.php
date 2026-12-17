<?php

namespace App\Domains\Webshop\Storefront\Models;

/**
 * Price texts of the shop page models (Melding: TAK-0183): formatPrice in hub/backend/src/webshop/storefront-pages.js
 * and the price per unit of a packaging (noteOf/savingOf in pack-price.js).
 */
final class ShopPrices
{
    /** An amount as "€ 1.234,50" (formatPrice: a plain space after the sign, Intl nl-NL digits). */
    public static function format(mixed $amount): string
    {
        $number = is_int($amount) || is_float($amount) ? (float) $amount : (is_numeric($amount) ? (float) $amount : NAN);
        if (is_nan($number)) {
            return '€ NaN';
        }
        $text = number_format(abs($number), 2, ',', '.');

        return '€ '.($number < 0 && $text !== '0,00' ? '-' : '').$text;
    }

    /**
     * The price per unit and the advantage of a packaging over loose units (noteOf).
     *
     * @return array{per: string, benefit: string}
     */
    public static function packNote(mixed $unitPrice, mixed $packPrice, mixed $factor, mixed $unit): array
    {
        $pack = (float) (is_numeric($packPrice) ? $packPrice : 0);
        $count = (float) (is_numeric($factor) ? $factor : 0);
        $unitText = JsValue::string($unit);
        $perUnit = self::round2($count != 0.0 ? $pack / $count : INF);
        $word = $unitText === 'st' ? 'stuk' : $unitText;
        $per = self::format($perUnit).' per '.$word;
        if ($unitPrice === null || ! (is_numeric($unitPrice) && (float) $unitPrice > 0)) {
            return ['per' => $per, 'benefit' => ''];
        }
        $single = (float) $unitPrice;
        $percent = (int) floor(($single - $pack / $count) / $single * 100 + 0.5);
        $perUnitSaving = self::round2($single - $pack / $count);
        $totalSaving = self::round2($single * $count - $pack);
        if (! ($percent >= 1 && $totalSaving > 0)) {
            return ['per' => $per, 'benefit' => ''];
        }

        return ['per' => $per, 'benefit' => '(−'.$percent.'% · '.self::format($perUnitSaving).' p/'.$unitText.' · '.self::format($totalSaving).' totaal)'];
    }

    /** Math.round((amount + Number.EPSILON) * 100) / 100. */
    private static function round2(float $amount): float
    {
        return floor(($amount + PHP_FLOAT_EPSILON) * 100 + 0.5) / 100;
    }
}
