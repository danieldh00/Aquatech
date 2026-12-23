<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Quotes\Quote;
use App\Domains\Quotes\Terms\QuoteTermsFile;
use App\Domains\Quotes\Terms\QuoteTermsFiles;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/** Beheer > Offerteteksten: the general terms (PDF) per kind of quote (ADR 0175, Melding: TAK-0400). */
final class QuoteTermsFilesController
{
    /** The current file per kind, null where none is set. */
    public function index(): JsonResponse
    {
        $files = [];
        foreach (array_keys(Quote::KINDS) as $kind) {
            $file = QuoteTermsFiles::current($kind);
            $files[$kind] = $file === null ? null : QuoteTermsFiles::view($file);
        }

        return new JsonResponse(['data' => $files]);
    }

    public function store(QuoteTermsFileRequest $request, string $kind, QuoteTermsFiles $files, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $file = $files->store($kind, $request->fileName(), $request->bytes(), $actor->id);
        $audit->record('quote_terms.stored', $actor->id, ['kind' => $kind, 'version' => $file->version, 'size' => $file->size]);

        return $this->index()->setStatusCode(201);
    }

    /** Any version, also one that was replaced: an acceptance refers to it. */
    public function show(string $file): Response
    {
        return QuoteTermsFiles::response(QuoteTermsFile::query()->select(QuoteTermsFile::COLUMNS)->whereKey($file)->first());
    }
}
