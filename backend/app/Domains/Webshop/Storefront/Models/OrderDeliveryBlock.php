<?php

namespace App\Domains\Webshop\Storefront\Models;

use Carbon\CarbonImmutable;

/**
 * The texts of the block "Levering" on the order page (Melding: TAK-0649): a heading with what the customer wants to know,
 * the steps and the lines. Picks every field by name, so nothing else of the answer reaches the page.
 *
 * @phpstan-type Delivery array{steps: list<string>, reached: int, expected_on: string|null, window: string, today: bool, sent: bool, pickup: bool, credit: string, lines: list<array{code: string, name: string, unit: string, qty: int}>}
 */
final class OrderDeliveryBlock
{
    private const array DAYS = ['zo', 'ma', 'di', 'wo', 'do', 'vr', 'za'];

    private const array MONTHS = ['januari', 'februari', 'maart', 'april', 'mei', 'juni', 'juli', 'augustus', 'september', 'oktober', 'november', 'december'];

    /**
     * @param  list<Delivery>  $deliveries
     * @return list<array{heading: string, steps: list<array{label: string, done: bool}>, reached: int, pickup: bool, credit: string, lines: list<array{name: string, qty: string}>}>
     */
    public static function of(array $deliveries): array
    {
        return array_map(static fn (array $delivery): array => [
            'heading' => self::heading($delivery),
            'steps' => array_map(static fn (string $label, int $index): array => ['label' => $label, 'done' => $index < $delivery['reached']], $delivery['steps'], array_keys($delivery['steps'])),
            'reached' => $delivery['reached'],
            'pickup' => $delivery['pickup'],
            'credit' => $delivery['credit'],
            'lines' => array_map(static fn (array $line): array => ['name' => $line['name'], 'qty' => trim($line['qty'].' '.$line['unit'])], $delivery['lines']),
        ], $deliveries);
    }

    /** @param  Delivery  $delivery */
    private static function heading(array $delivery): string
    {
        $last = count($delivery['steps']);

        return match (true) {
            $delivery['reached'] >= $last => $delivery['steps'][$last - 1],
            $delivery['sent'] => 'Onderweg naar jou',
            $delivery['today'] => 'Wordt vandaag bezorgd',
            $delivery['expected_on'] !== null => ($delivery['pickup'] ? 'Verwacht klaar: ' : 'Verwachte levering: ').self::day($delivery['expected_on']).($delivery['window'] !== '' ? ', '.$delivery['window'] : ''),
            default => 'Levertijd volgt',
        };
    }

    /** A date as "do 7 januari". */
    public static function day(string $iso): string
    {
        $day = CarbonImmutable::parse($iso);

        return self::DAYS[$day->dayOfWeek].' '.$day->day.' '.self::MONTHS[$day->month - 1];
    }
}
