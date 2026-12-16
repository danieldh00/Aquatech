<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Conversion\SizeConversion;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Converts the sizes of the confirmed articles; an article that does not hold is reported, the rest goes through.
 */
final class ApplySizeConversionController
{
    public function __invoke(Request $request, SizeConversion $conversion, AuditLog $audit): JsonResponse
    {
        $request->validate(['ids' => ['required', 'array', 'min:1', 'max:'.SizeConversion::MAX_ROWS], 'ids.*' => ['uuid', 'distinct']]);
        /** @var User $actor */
        $actor = $request->user();
        $ids = array_values(array_filter($request->array('ids'), is_string(...)));
        $outcome = $conversion->apply($ids);
        $audit->record('articles.sizes_converted', $actor->id, ['count' => $outcome['converted'], 'skipped' => count($outcome['skipped'])]);

        return new JsonResponse($outcome);
    }
}
