<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Planner\Recognition\AiDailyQuota;
use App\Domains\Purchasing\Documents\OrderDocumentFailed;
use App\Domains\Purchasing\Documents\OrderDocumentMatcher;
use App\Domains\Purchasing\Documents\OrderDocumentReader;
use App\Domains\Settings\AiModels;
use App\Domains\Settings\Settings;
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
    private const int MAX_KILOBYTES = 10240;

    public function __invoke(Request $request, Settings $settings, AiDailyQuota $quota, OrderDocumentReader $reader, OrderDocumentMatcher $matcher, AuditLog $audit): JsonResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:'.self::MAX_KILOBYTES]]);
        $file = $request->file('file');
        $path = $file?->getRealPath();
        $bytes = is_string($path) ? file_get_contents($path) : false;
        if (! is_string($bytes) || ! str_starts_with($bytes, '%PDF-')) {
            return self::error('invalid_file', 'Alleen een PDF-bestand kan worden ingelezen.', 422);
        }
        if (! $settings->bool('aiEnabled')) {
            return self::error('disabled', 'Inlezen met AI staat uit (Beheer > Instellingen > AI). Vul de regels met de hand in.', 409);
        }
        $apiKey = $settings->string('anthropicApiKey');
        if ($apiKey === '') {
            return self::error('not_configured', 'Inlezen is niet ingesteld: een beheerder kan de API-sleutel invullen bij Beheer > Instellingen > AI.', 409);
        }
        $model = $settings->string('aiModel');
        $model = array_key_exists($model, AiModels::SELECTABLE) ? $model : AiModels::DEFAULT;
        if (! $quota->take()) {
            return self::error('daily_limit', 'Het dagelijkse maximum voor AI-verzoeken is bereikt. Probeer het morgen opnieuw of vul de regels met de hand in.', 429);
        }

        /** @var User $user */
        $user = $request->user();
        try {
            $read = $reader->read($apiKey, $model, base64_encode($bytes));
        } catch (OrderDocumentFailed $error) {
            if (in_array($error->errorCode, ['auth', 'no_credit', 'rate_limited', 'api_error'], true)) {
                $quota->release();
            }
            $audit->record('purchasing.document_read_failed', $user->id, ['code' => $error->errorCode]);

            return self::error($error->errorCode, $error->getMessage(), $error->status);
        }
        $proposal = $matcher->match($read['answer']);
        $audit->record('purchasing.document_read', $user->id, ['kind' => $proposal['kind'], 'lines' => count($proposal['lines'])]);

        return new JsonResponse(['proposal' => $proposal, 'model' => $read['model']], 200, ['Cache-Control' => 'no-store']);
    }

    private static function error(string $code, string $message, int $status): JsonResponse
    {
        return new JsonResponse(['code' => $code, 'message' => $message], $status, ['Cache-Control' => 'no-store']);
    }
}
