<?php

namespace App\Domains\Quotes\Installation;

use App\Domains\Invoices\Http\InvoiceData;

/**
 * What the customer may read of the contents of a post (Melding: TAK-0410): quantity, unit and name, and only of a post with
 * "Inhoud tonen aan klant" on. This is the single place that decides it, for the public page, the PDF, the invoice and the
 * preview: a price, a time, a rate, machine costs, hours and notes never leave this class.
 *
 * @phpstan-import-type Part from InstallationInput
 *
 * @phpstan-type Content array{quantity: string, unit: string|null, name: string}
 */
final class PostContents
{
    /**
     * @param  array<string, mixed>|null  $installation  as stored on the quote line
     * @return list<Content>
     */
    public static function of(?array $installation, string $description): array
    {
        $raw = $installation['post'] ?? null;
        if (! is_array($raw)) {
            return [];
        }
        $post = InstallationInput::post($raw);
        if (! $post['show_contents']) {
            return [];
        }
        if ($post['kind'] === 'werk') {
            // Work has no articles: what was done and how much of it, unless that amount is a number of hours.
            $quantity = $post['quantity_hundredths'] ?? 0;

            return $quantity === 0 || $post['unit'] === null || InstallationCalculator::isHourUnit($post['unit']) ? [] : [['quantity' => InvoiceData::quantity($quantity), 'unit' => $post['unit'], 'name' => $description]];
        }
        $found = [];
        foreach ($post['parts'] as $part) {
            if ($part['kind'] !== 'artikel' || $part['hidden'] || $part['quantity_hundredths'] === 0) {
                continue;
            }
            // The same article in several combinations is one row for the customer.
            $key = ($part['article_id'] ?? $part['code'] ?? $part['description']).'|'.$part['unit'];
            $found[$key] = ['quantity' => ($found[$key]['quantity'] ?? 0) + $part['quantity_hundredths'], 'unit' => $part['unit'], 'name' => $found[$key]['name'] ?? $part['description']];
        }

        return array_values(array_map(static fn (array $row): array => [...$row, 'quantity' => InvoiceData::quantity($row['quantity'])], $found));
    }

    /**
     * One row as text, for the PDF and the invoice: "2,5 m Slang".
     *
     * @param  Content  $content
     */
    public static function text(array $content): string
    {
        return implode(' ', array_filter([str_replace('.', ',', $content['quantity']), (string) $content['unit'], $content['name']], static fn (string $part): bool => $part !== ''));
    }
}
