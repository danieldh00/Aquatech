<?php

namespace App\Domains\Invoices\Visma;

use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\InvoiceLine;
use App\Domains\Invoices\InvoiceMath;
use App\Domains\Klanten\Debtor;

/**
 * The bodies Visma expects (ADR 0051, field names as in hub/backend/src/verkoop/visma.js; not tested against the
 * sandbox yet): a debtor as customer and an invoice as customer invoice, every line on the Visma article of its
 * revenue category. Visma numbers itself; our number goes along as reference.
 */
final class VismaPayload
{
    /**
     * Free address lines as the fields of Visma; the last line may be a country code.
     *
     * @return array{address1: string, address2: string, postal: string, city: string, country: string}
     */
    public static function splitAddress(?string $text): array
    {
        $lines = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', (string) $text) ?: []), static fn (string $line): bool => $line !== ''));
        $country = 'NL';
        if (count($lines) > 1 && preg_match('/^[A-Z]{2}$/', $lines[count($lines) - 1]) === 1) {
            $country = (string) array_pop($lines);
        }
        $postal = '';
        $city = '';
        $last = count($lines) > 1 ? $lines[count($lines) - 1] : '';
        if (preg_match('/^(\d{4}\s?[A-Za-z]{2}|\d{4,5})\s+(.+)$/', $last, $match) === 1) {
            $postal = (string) preg_replace('/^(\d{4})([A-Z]{2})$/', '$1 $2', strtoupper($match[1]));
            $city = $match[2];
            array_pop($lines);
        } elseif ($last !== '') {
            $city = $last;
            array_pop($lines);
        }

        return ['address1' => $lines[0] ?? '', 'address2' => implode(', ', array_slice($lines, 1)), 'postal' => $postal, 'city' => $city, 'country' => $country];
    }

    /**
     * @return array<string, bool|string>
     */
    public static function customer(Debtor $debtor, string $termsOfPaymentId): array
    {
        $address = self::splitAddress($debtor->address);
        $business = ($debtor->vat_number ?? '') !== '' || ($debtor->contact ?? '') !== '';

        return array_filter([
            'CustomerNumber' => (string) $debtor->number,
            'Name' => mb_substr($debtor->name, 0, 50),
            'IsPrivatePerson' => ! $business,
            'IsActive' => true,
            'InvoiceAddress1' => mb_substr($address['address1'], 0, 50),
            'InvoiceAddress2' => mb_substr($address['address2'], 0, 50),
            'InvoicePostalCode' => mb_substr($address['postal'], 0, 10),
            'InvoiceCity' => mb_substr($address['city'], 0, 50),
            'InvoiceCountryCode' => $address['country'],
            'EmailAddress' => (string) $debtor->email,
            'Telephone' => (string) $debtor->phone,
            'ContactPersonName' => (string) $debtor->contact,
            'VatNumber' => (string) $debtor->vat_number,
            'TermsOfPaymentId' => $termsOfPaymentId,
        ], static fn (bool|string $value): bool => $value !== '');
    }

    /**
     * The customer invoice, or the names of the revenue categories that have no Visma article yet.
     *
     * @param  array<string, string>  $articles  Visma article per revenue category
     * @param  array<string, array{name: string, account: string}>  $categories  the revenue categories of Facturen
     * @return array{body?: array<string, mixed>, missing?: list<string>}
     */
    public static function invoice(Invoice $invoice, string $customerId, array $articles, array $categories, ?string $creditedVismaId): array
    {
        $customer = $invoice->customer;
        $address = self::splitAddress($customer['address'] ?? null);
        $credit = $invoice->isCredit();
        $regular = $invoice->lines->reject(static fn (InvoiceLine $line): bool => $line->is_deposit)->sum('amount_cents');
        // The discount as a fraction of the regular subtotal; a deducted deposit is an amount after discount already.
        // Discount and regular subtotal carry the same sign (both negative on a credit), so the fraction stays positive.
        $fraction = is_numeric($regular) && (int) $regular !== 0 ? round($invoice->discount_total_cents / (int) $regular, 6) : 0.0;
        $rows = [[
            'LineNumber' => 0, 'IsTextRow' => true,
            'Text' => mb_substr(($credit ? 'Creditfactuur ' : 'Factuur ').$invoice->number.($invoice->reference !== null ? ' – '.$invoice->reference : ''), 0, 250),
        ]];
        $missing = [];
        foreach ($invoice->lines as $line) {
            if ($line->isHeading()) {
                $rows[] = ['LineNumber' => count($rows), 'IsTextRow' => true, 'Text' => mb_substr($line->description, 0, 250)];

                continue;
            }
            $key = InvoiceMath::key($line->revenue_group, $line->vat_rate);
            $articleId = $articles[$key] ?? null;
            if ($articleId === null) {
                $missing[$key] = $categories[$key]['name'] ?? $key;

                continue;
            }
            $rows[] = [
                'LineNumber' => count($rows), 'ArticleId' => $articleId, 'IsTextRow' => false,
                'Text' => mb_substr($line->description.($line->code !== null ? ' ('.$line->code.')' : ''), 0, 250),
                'UnitPrice' => $line->unit_price_cents / 100, 'Quantity' => $line->quantity_hundredths / 100,
                'DiscountPercentage' => $line->is_deposit ? 0 : $fraction,
            ];
        }
        if ($missing !== []) {
            return ['missing' => array_values($missing)];
        }
        $business = ($customer['vat_number'] ?? null) !== null || ($customer['contact'] ?? null) !== null;

        return ['body' => array_filter([
            'CustomerId' => $customerId,
            'InvoiceDate' => $invoice->invoice_date->toDateString(),
            'DueDate' => $invoice->due_date->toDateString(),
            'IsCreditInvoice' => $credit,
            'CreditedInvoiceId' => $credit ? $creditedVismaId : null,
            // Webshop invoices carry prices incl. VAT; Visma takes the VAT from the article.
            'IncludesVat' => $invoice->prices_incl,
            'YourReference' => mb_substr((string) ($customer['contact'] ?? ''), 0, 50),
            'OurReference' => $invoice->number,
            'InvoiceCustomerName' => mb_substr($invoice->customer_name, 0, 50),
            'InvoiceAddress1' => mb_substr($address['address1'], 0, 50),
            'InvoiceAddress2' => mb_substr($address['address2'], 0, 50),
            'InvoicePostalCode' => mb_substr($address['postal'], 0, 10),
            'InvoiceCity' => mb_substr($address['city'], 0, 50),
            'InvoiceCountryCode' => $address['country'],
            'CustomerIsPrivatePerson' => ! $business,
            'EuThirdParty' => false,
            'RotReducedInvoicingType' => 0,
            'Rows' => $rows,
        ], static fn (mixed $value): bool => $value !== null && $value !== '')];
    }
}
