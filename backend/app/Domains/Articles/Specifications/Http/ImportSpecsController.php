<?php

namespace App\Domains\Articles\Specifications\Http;

use App\Domains\Articles\Http\ImportArticlesRequest;
use App\Domains\Articles\Specifications\SpecTransfer;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use App\Support\Spreadsheet\SpreadsheetException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/**
 * Checks a filled-in specifications file (preview: old and new per cell, errors) or saves its changes. Both steps take
 * the same file, so the server keeps nothing in between; rows with errors are always left out.
 */
final class ImportSpecsController
{
    /** At most this many changes come along in the preview (all are saved). */
    private const int PREVIEW_LIMIT = 2000;

    public function __invoke(ImportArticlesRequest $request, SpecTransfer $transfer, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $plan = $transfer->plan($request->bytes());
        } catch (SpreadsheetException $exception) {
            throw ValidationException::withMessages(['file' => [$exception->getMessage()]]);
        }

        $summary = ['rows' => $plan['rows'], 'change_count' => count($plan['changes']), 'unchanged' => $plan['unchanged'], 'error_count' => count($plan['errors'])];
        if (! $request->applying()) {
            return new JsonResponse([
                ...$summary,
                'changes' => array_map(static fn (array $change): array => ['code' => $change['code'], 'attribute' => $change['attribute'], 'old' => $change['old'], 'new' => $change['new']], array_slice($plan['changes'], 0, self::PREVIEW_LIMIT)),
                'errors' => array_slice($plan['errors'], 0, self::PREVIEW_LIMIT),
            ]);
        }

        $changed = $transfer->apply($plan);
        $audit->record('articles.specs_imported', $actor->id, ['changed' => $changed, 'skipped' => count($plan['errors'])]);

        return new JsonResponse([...$summary, 'changed' => $changed]);
    }
}
