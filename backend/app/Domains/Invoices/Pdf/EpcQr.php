<?php

namespace App\Domains\Invoices\Pdf;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;

/**
 * The EPC-QR ("SEPA payment code") of an invoice: a Dutch banking app scans it and fills in the beneficiary, IBAN,
 * amount and reference (TAK-0041). Built from the company IBAN and the invoice, returned as a matrix the PDF draws
 * as squares, so no image library is needed.
 */
final class EpcQr
{
    /**
     * The payload of the BCD 002 standard (version 2, UTF-8, SEPA credit transfer, EUR). Null when the IBAN or the
     * amount cannot be used.
     */
    public static function payload(string $name, string $iban, string $bic, int $cents, string $reference): ?string
    {
        $iban = strtoupper((string) preg_replace('/\s+/', '', $iban));
        if (trim($name) === '' || $cents <= 0 || preg_match('/^[A-Z]{2}[0-9]{2}[A-Z0-9]{10,30}$/', $iban) !== 1) {
            return null;
        }
        $clean = static fn (string $value, int $length): string => mb_substr(trim((string) preg_replace('/[\r\n]+/', ' ', $value)), 0, $length);

        return implode("\n", [
            'BCD', '002', '1', 'SCT',
            $clean(strtoupper((string) preg_replace('/\s+/', '', $bic)), 11),
            $clean($name, 70),
            $iban,
            'EUR'.number_format($cents / 100, 2, '.', ''),
            '', '',
            $clean($reference, 140),
        ]);
    }

    /**
     * The dark modules of the code, row by row (true = dark).
     *
     * @return list<list<bool>>
     */
    public static function matrix(string $payload): array
    {
        $matrix = Encoder::encode($payload, ErrorCorrectionLevel::M(), 'UTF-8')->getMatrix();
        $rows = [];
        for ($y = 0; $y < $matrix->getHeight(); $y++) {
            $row = [];
            for ($x = 0; $x < $matrix->getWidth(); $x++) {
                $row[] = $matrix->get($x, $y) === 1;
            }
            $rows[] = $row;
        }

        return $rows;
    }
}
