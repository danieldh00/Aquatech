<?php

namespace App\Domains\Stock\Files;

use App\Domains\Articles\Media\ImageCleaner;
use App\Domains\Articles\Media\PdfCheck;
use App\Domains\Stock\StockText;
use App\Support\Spreadsheet\SpreadsheetException;
use App\Support\Spreadsheet\ZipReader;
use Illuminate\Validation\ValidationException;

/**
 * Checks an uploaded file on its content, never on its name or the type the browser sends (Melding: TAK-0677): a PDF without
 * active content, a photo (place and camera are removed, the way up is kept) or an Excel workbook without macros. Everything else is refused.
 */
final class StockFileCheck
{
    /** Largest file in kilobytes. */
    public const int MAX_KILOBYTES = 10240;

    /** Largest side of a photo in pixels; the picture is not decoded here, so this costs no memory. */
    private const int MAX_SIDE = 12000;

    private const string XLSX = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    /**
     * @return array{bytes: string, mime: string, extension: string}
     *
     * @throws ValidationException
     */
    public static function check(string $bytes): array
    {
        if (str_starts_with($bytes, '%PDF-')) {
            $problem = PdfCheck::problem($bytes);
            if ($problem !== null) {
                $text = __('articles.'.$problem);
                throw self::refused(is_string($text) ? $text : $problem);
            }

            return ['bytes' => $bytes, 'mime' => 'application/pdf', 'extension' => 'pdf'];
        }
        if (str_starts_with($bytes, "PK\x03\x04")) {
            self::checkWorkbook($bytes);

            return ['bytes' => $bytes, 'mime' => self::XLSX, 'extension' => 'xlsx'];
        }
        $image = ImageCleaner::clean($bytes, self::MAX_KILOBYTES * 1024, self::MAX_SIDE);
        if ($image === null) {
            throw self::refused(StockText::get('file_type'));
        }

        $clean = $image['mime'] === 'image/jpeg' ? PhotoOrientation::keep($bytes, $image['bytes']) : $image['bytes'];

        return ['bytes' => $clean, 'mime' => $image['mime'], 'extension' => match ($image['mime']) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            default => 'webp',
        }];
    }

    /** The name to show and download: no path or control characters, with the extension of what the file really is. */
    public static function name(string $original, string $extension): string
    {
        $base = basename(str_replace('\\', '/', $original));
        $base = preg_replace('/[^\p{L}\p{N} ._()+&,-]+/u', '', $base) ?? '';
        $base = trim(preg_replace('/\.(pdf|xlsx|jpe?g|png|webp)$/i', '', $base) ?? '', ' .');

        return mb_substr($base === '' ? 'bestand' : $base, 0, 150).'.'.$extension;
    }

    /** An .xlsx workbook: the list of contents names a workbook without macros (.xlsm and .xltm name another type). */
    private static function checkWorkbook(string $bytes): void
    {
        try {
            $zip = new ZipReader($bytes);
            $types = $zip->has('xl/workbook.xml') ? $zip->read('[Content_Types].xml') : null;
        } catch (SpreadsheetException $error) {
            throw self::refused($error->getMessage());
        }
        // The names can also be written with character references (&#118;baProject).
        $types = html_entity_decode($types ?? '', ENT_QUOTES | ENT_XML1);
        if (! str_contains($types, self::XLSX.'.main+xml')) {
            throw self::refused(StockText::get(stripos($types, 'macroEnabled') === false ? 'file_type' : 'file_macros'));
        }
        if (preg_match('/vbaProject|macroEnabled|<!DOCTYPE/i', $types) === 1 || $zip->has('xl/vbaProject.bin')) {
            throw self::refused(StockText::get('file_macros'));
        }
    }

    private static function refused(string $message): ValidationException
    {
        return ValidationException::withMessages(['file' => [$message]]);
    }
}
