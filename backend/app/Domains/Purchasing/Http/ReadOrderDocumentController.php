<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Purchasing\Documents\OrderDocumentFailed;
use App\Domains\Purchasing\Documents\OrderDocumentMatcher;
use App\Domains\Purchasing\Documents\SupplierDocumentReading;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/purchasing/documents/read: reads a supplier PDF (order confirmation, pro forma or invoice) with the AI of
 * the organisation and answers a proposal for the receipt form: supplier, number, lines linked to articles and freight
 * (TAK-0021). Nothing is stored or booked here; the user checks the proposal first. Shares the daily AI ceiling.
 */
final class ReadOrderDocumentController
{
    /** Largest PDF in kilobytes. */
    public const int MAX_KILOBYTES = 10240;

    public function __invoke(Request $request, SupplierDocumentReading $reading, OrderDocumentMatcher $matcher, AuditLog $audit): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $bytes = self::upload($request);
        try {
            $read = $reading->read($bytes);
        } catch (OrderDocumentFailed $error) {
            return self::failed($error, $audit, $user, 'purchasing.document_read_failed');
        }
        $proposal = $matcher->match($read['answer']);
        $audit->record('purchasing.document_read', $user->id, ['kind' => $proposal['kind'], 'lines' => count($proposal['lines'])]);

        return new JsonResponse(['proposal' => $proposal, 'model' => $read['model']], 200, ['Cache-Control' => 'no-store']);
    }

    /** The bytes of the uploaded file (validated: present, at most MAX_KILOBYTES); empty when it cannot be read. */
    public static function upload(Request $request): string
    {
        $request->validate(['file' => ['required', 'file', 'max:'.self::MAX_KILOBYTES]]);
        $path = $request->file('file')?->getRealPath();
        $bytes = is_string($path) ? file_get_contents($path) : false;

        return is_string($bytes) ? $bytes : '';
    }

    /** The answer for a failed read; a failure of the AI itself is written to the audit log (only the code). */
    public static function failed(OrderDocumentFailed $error, AuditLog $audit, User $user, string $action): JsonResponse
    {
        if (! in_array($error->errorCode, ['invalid_file', 'disabled', 'not_configured', 'daily_limit'], true)) {
            $audit->record($action, $user->id, ['code' => $error->errorCode]);
        }

        return new JsonResponse(['code' => $error->errorCode, 'message' => $error->getMessage()], $error->status, ['Cache-Control' => 'no-store']);
    }
}
