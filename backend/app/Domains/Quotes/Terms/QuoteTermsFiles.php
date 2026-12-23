<?php

namespace App\Domains\Quotes\Terms;

use App\Domains\Quotes\Quote;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * The general terms (PDF) per kind of quote (ADR 0175, Melding: TAK-0400): the newest version counts, older ones stay so
 * the version a customer accepted still opens.
 *
 * @phpstan-type TermsFile array{id: string, version: int, name: string, uploaded_at: string|null}
 */
final class QuoteTermsFiles
{
    /** With the quote PDF a mail must stay under the 3 MB of attachments that Microsoft Graph takes at once. */
    public const int MAX_KILOBYTES = 2000;

    public static function current(string $kind): ?QuoteTermsFile
    {
        return QuoteTermsFile::query()->select(QuoteTermsFile::COLUMNS)->where('kind', $kind)->orderByDesc('version')->first();
    }

    /** The terms that go with a quote: the accepted version once the customer agreed, else the current one of its kind. */
    public static function of(Quote $quote): ?QuoteTermsFile
    {
        $accepted = self::accepted($quote);
        if ($accepted !== null) {
            return QuoteTermsFile::query()->select(QuoteTermsFile::COLUMNS)->whereKey($accepted['id'])->first();
        }

        return $quote->acceptance === null ? self::current($quote->kind) : null;
    }

    /**
     * The version the customer agreed to, as kept in the evidence of the acceptance.
     *
     * @return TermsFile|null
     */
    public static function accepted(Quote $quote): ?array
    {
        $file = $quote->acceptance['terms_file'] ?? null;
        if (! is_array($file) || ! is_string($file['id'] ?? null) || ! is_int($file['version'] ?? null)) {
            return null;
        }

        return [
            'id' => $file['id'], 'version' => $file['version'], 'name' => is_string($file['name'] ?? null) ? $file['name'] : '',
            'uploaded_at' => is_string($file['uploaded_at'] ?? null) ? $file['uploaded_at'] : null,
        ];
    }

    /**
     * @return TermsFile
     */
    public static function view(QuoteTermsFile $file): array
    {
        return ['id' => $file->id, 'version' => $file->version, 'name' => $file->name, 'uploaded_at' => $file->created_at?->toIso8601ZuluString()];
    }

    /** Keeps a checked PDF as the next version of this kind. */
    public function store(string $kind, string $name, string $bytes, string $userId): QuoteTermsFile
    {
        return DB::transaction(function () use ($kind, $name, $bytes, $userId): QuoteTermsFile {
            // Two uploads at once must not take the same version number.
            self::lock($kind);

            return QuoteTermsFile::query()->create([
                'kind' => $kind, 'version' => (self::current($kind)->version ?? 0) + 1,
                'name' => $name, 'size' => strlen($bytes), 'content_hash' => hash('sha256', $bytes),
                'data' => Crypt::encryptString($bytes), 'created_by' => $userId,
            ]);
        });
    }

    /** Holds the terms of a kind until the end of the transaction: no new version comes in between. */
    public static function lock(string $kind): void
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['quote_terms_files:'.$kind]);
    }

    public static function bytes(QuoteTermsFile $file): string
    {
        return Crypt::decryptString(QuoteTermsFile::query()->select(['id', 'data'])->whereKey($file->id)->sole()->data);
    }

    /** The PDF as an answer to staff or the customer; 404 without a file. */
    public static function response(?QuoteTermsFile $file): Response
    {
        abort_if($file === null, 404);

        return new Response(self::bytes($file), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$file->name.'"',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
