<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Conversion\CodeConversion;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Converts the confirmed lines; a line that does not hold is reported, the rest goes through.
 */
final class ApplyCodeConversionController
{
    public function __invoke(ApplyCodeConversionRequest $request, CodeConversion $conversion, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $outcome = $conversion->apply($request->lines());
        $audit->record('articles.codes_converted', $actor->id, ['count' => $outcome['converted'], 'rejected' => count($outcome['results']) - $outcome['converted']]);

        return new JsonResponse($outcome);
    }
}
