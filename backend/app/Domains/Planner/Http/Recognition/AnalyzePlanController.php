<?php

namespace App\Domains\Planner\Http\Recognition;

use App\Domains\Audit\AuditLog;
use App\Domains\Planner\Recognition\AiDailyQuota;
use App\Domains\Planner\Recognition\PlanRecognitions;
use App\Domains\Planner\Recognition\PlanRecognizer;
use App\Domains\Planner\Recognition\RecognitionFailed;
use App\Domains\Planner\Recognition\RecognitionPrompt;
use App\Domains\Settings\AiModels;
use App\Domains\Settings\AiUsageRecorder;
use App\Domains\Settings\Settings;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Reads a garden plan (an image as data URL) with the AI of the organisation (ADR 0078): scale, areas and elements in
 * pixels of that image. The same drawing gives the stored answer without cost; `fresh: true` asks the AI again.
 * Errors keep the codes of the old application: invalid_image 400, disabled/not_configured 409, daily_limit 429,
 * hourly_limit 429 (setting `aiHourlyPerIp`: attempts that are not answered from storage, per visitor address per hour,
 * IPv6 per /64; a refused or failed AI call counts too, as in the old app).
 */
final class AnalyzePlanController
{
    /** Media types the AI reads, as the prefix of the data URL. */
    private const string IMAGE_PREFIX = '/^data:(image\/(?:jpeg|png|webp));base64,/';

    /** Largest data URL in characters (the planner shrinks a photo before; about 7.5 MB of image). */
    private const int MAX_IMAGE_CHARS = 10 * 1024 * 1024;

    /** Largest image side in pixels (as the old application). */
    private const int MAX_SIDE = 8000;

    public function __invoke(Request $request, Settings $settings, AiDailyQuota $quota, PlanRecognitions $recognitions, PlanRecognizer $recognizer, AuditLog $audit, AiUsageRecorder $usage): JsonResponse
    {
        $image = $request->input('image');
        $width = $request->input('width');
        $height = $request->input('height');
        $parts = is_string($image) ? self::imageParts($image) : null;
        if ($parts === null || ! self::side($width) || ! self::side($height)) {
            return self::error('invalid_image', 'Ongeldige afbeelding.', 400);
        }
        [$mediaType, $base64] = $parts;
        $width = is_numeric($width) ? (int) $width : 0;
        $height = is_numeric($height) ? (int) $height : 0;
        if (! $settings->bool('aiEnabled')) {
            return self::error('disabled', 'Automatisch herkennen met AI staat uit (Beheer > Koppelingen > AI-sleutel). De lokale herkenning en tekenen werken wel.', 409);
        }
        $apiKey = $settings->string('anthropicApiKey');
        if ($apiKey === '') {
            return self::error('not_configured', 'Automatisch herkennen is niet ingesteld: een beheerder kan de API-sleutel invullen bij Beheer > Koppelingen > AI-sleutel.', 409);
        }
        $model = $settings->string('aiModel');
        $model = array_key_exists($model, AiModels::SELECTABLE) ? $model : AiModels::DEFAULT;
        $hash = hash('sha256', $mediaType.':'.$base64);
        $version = RecognitionPrompt::version();

        if ($request->input('fresh') !== true) {
            $known = $recognitions->findAi($hash, $model, $version);
            if ($known !== null) {
                return self::answer([...$known['result'], 'recognition' => ['id' => $known['id'], 'cached' => true, 'learned' => $known['learned']]]);
            }
        }
        $visitorKey = 'plan-ai-ip:'.self::visitorOf((string) $request->ip());
        if (RateLimiter::attempt($visitorKey, $settings->int('aiHourlyPerIp'), static fn (): bool => true, 3600) === false) {
            return self::error('hourly_limit', 'Te veel herkenningen vanaf dit adres in het afgelopen uur. Probeer het later opnieuw of teken het plan zelf.', 429);
        }
        if (! $quota->take()) {
            return self::error('daily_limit', 'Het dagelijkse maximum voor automatisch herkennen is bereikt. Probeer het morgen opnieuw of teken het plan zelf.', 429);
        }

        /** @var User $user */
        $user = $request->user();
        try {
            $read = $recognizer->recognize($apiKey, $model, $mediaType, $base64, $width, $height);
        } catch (RecognitionFailed $error) {
            if (! $error->billed()) {
                // Nothing was read: a failure of the service or the key does not cost a recognition of today.
                $quota->release();
            }
            $audit->record('plan_herkenning_mislukt', $user->id, ['code' => $error->errorCode]);

            return self::error($error->errorCode, $error->getMessage(), $error->status);
        }
        $usage->record('plan_analyse', $read['model'], $read['usage'] ?? [], $user->id);
        $result = RecognitionPrompt::validate($read['answer'], $width, $height);
        $id = $recognitions->saveAi($user->id, $hash, $model, $version, $result);
        $audit->record('plan_herkend', $user->id, ['areas' => count($result['areas']), 'elements' => count($result['elements']), 'scale' => is_string($result['scale']['method'] ?? null) ? $result['scale']['method'] : '']);

        return self::answer([...$result, 'model' => $read['model'], 'recognition' => ['id' => $id, 'cached' => false, 'learned' => false]]);
    }

    /**
     * Media type and base64 data of a data URL, or null. The data is checked with a strict decode, not a regular
     * expression: a pattern over several megabytes can hit the PCRE limits.
     *
     * @return array{0: string, 1: string}|null
     */
    private static function imageParts(string $image): ?array
    {
        if (strlen($image) > self::MAX_IMAGE_CHARS || preg_match(self::IMAGE_PREFIX, substr($image, 0, 40), $match) !== 1) {
            return null;
        }
        $base64 = substr($image, strlen($match[0]));
        if ($base64 === '' || base64_decode($base64, true) === false) {
            return null;
        }

        return [$match[1], $base64];
    }

    /** The visitor as the old app counted it: an IPv4 address, or the /64 network of an IPv6 address. */
    private static function visitorOf(string $ip): string
    {
        $packed = @inet_pton($ip);
        if ($packed === false || strlen($packed) !== 16) {
            return $ip;
        }

        return bin2hex(substr($packed, 0, 8)).'::/64';
    }

    private static function side(mixed $value): bool
    {
        return is_numeric($value) && (float) $value > 0 && (float) $value <= self::MAX_SIDE;
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private static function answer(array $body): JsonResponse
    {
        return new JsonResponse($body, 200, ['Cache-Control' => 'no-store']);
    }

    private static function error(string $code, string $message, int $status): JsonResponse
    {
        return new JsonResponse(['error' => $code, 'message' => $message], $status, ['Cache-Control' => 'no-store']);
    }
}
