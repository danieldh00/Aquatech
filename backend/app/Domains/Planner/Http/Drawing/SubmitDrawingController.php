<?php

namespace App\Domains\Planner\Http\Drawing;

use App\Domains\Audit\AuditLog;
use App\Domains\Planner\Drawing\DrawingSubmissions;
use App\Domains\Planner\Http\PlanRequest;
use App\Domains\Settings\Modules;
use App\Domains\Settings\Spam\SpamGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Submits a drawing without an account (ADR 0078): contact details, consent and the drawing. SpamGuard (ADR 0121) checks
 * the limits per visitor and per e-mail address, the honeypot `website`, the fill time `form_ms` and the captcha; a
 * filled honeypot gets the same answer as a success, so a bot does not learn it was recognised. Answers and codes as
 * the old application: 400 invalid or captcha_failed, 404 not_available, 413 too_large, 422 too_fast, 429 limits,
 * 503 queue_full or captcha_unavailable.
 */
final class SubmitDrawingController
{
    public const array LIMITS = ['name' => 80, 'email' => 120, 'phone' => 30, 'address' => 300, 'question' => 2000];

    /** Largest drawing in characters of JSON, background included (the planner shrinks the background before). */
    public const int MAX_CHARS = 2 * 1024 * 1024;

    public function __invoke(Request $request, Modules $modules, DrawingSubmissions $submissions, AuditLog $audit, SpamGuard $spam): JsonResponse
    {
        if (! $modules->isOn('tekening-indienen')) {
            return self::error('not_available', 'Bij deze organisatie kun je (nog) geen tekening indienen.', 404);
        }
        $refusal = $spam->check($request, 'drawing_submit', (string) $request->ip(), self::text($request->input('email'), self::LIMITS['email']), true);
        if ($refusal !== null) {
            return $refusal['silent'] ? new JsonResponse(['ok' => true, 'reference' => 'ONTVANGEN'], 201) : SpamGuard::response($refusal);
        }
        $contact = [
            'name' => self::text($request->input('name'), self::LIMITS['name']),
            'email' => mb_strtolower(self::text($request->input('email'), self::LIMITS['email'])),
            'phone' => self::text($request->input('phone'), self::LIMITS['phone']),
            'address' => self::text($request->input('address'), self::LIMITS['address']),
            'question' => self::text($request->input('question'), self::LIMITS['question']),
        ];
        $problem = match (true) {
            mb_strlen($contact['name']) < 2 => 'Vul je naam in.',
            filter_var($contact['email'], FILTER_VALIDATE_EMAIL) === false => 'Vul een geldig e-mailadres in.',
            $contact['phone'] !== '' && preg_match('/^[+0-9 ()\/.-]{6,30}$/', $contact['phone']) !== 1 => 'Ongeldig telefoonnummer.',
            $request->input('consent') !== true => 'Geef toestemming om je gegevens te gebruiken voor deze aanvraag.',
            default => null,
        };
        if ($problem !== null) {
            return self::error('invalid', $problem, 400);
        }
        $drawing = $request->input('data');
        if (! is_array($drawing) || array_is_list($drawing) || ! is_array($drawing['areas'] ?? null)) {
            return self::error('invalid', 'Ongeldige tekening.', 400);
        }
        if ($drawing['areas'] === []) {
            return self::error('invalid', 'Teken eerst minstens één vlak van je tuin.', 400);
        }
        if (! PlanRequest::safeDrawing($drawing)) {
            return self::error('invalid', 'Ongeldige tekening.', 400);
        }
        $size = strlen((string) json_encode($drawing));
        if ($size > self::MAX_CHARS) {
            return self::error('too_large', 'De tekening is te groot (maximaal 2 MB, inclusief de achtergrond).', 413);
        }
        if (! $submissions->hasRoom($size)) {
            return self::error('queue_full', 'Er liggen op dit moment te veel tekeningen te wachten. Probeer het over een paar dagen opnieuw of neem contact op.', 503);
        }
        if (! $submissions->takeDaily()) {
            return self::error('rate_limited', 'Er zijn vandaag al veel tekeningen ingediend. Probeer het morgen opnieuw.', 429);
        }

        /** @var array<string, mixed> $drawing */
        $plan = $submissions->submit($contact, $drawing);
        // No personal data in the audit log.
        $audit->record('tekening_ingediend', null, ['plan' => $plan['id'], 'via' => DrawingSubmissions::VIA]);

        return new JsonResponse(['ok' => true, 'reference' => $plan['reference']], 201);
    }

    /** Text without control characters, trimmed and shortened. */
    private static function text(mixed $value, int $length): string
    {
        $text = is_string($value) ? $value : (is_int($value) || is_float($value) ? (string) $value : '');

        return mb_substr(trim((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text)), 0, $length);
    }

    private static function error(string $code, string $message, int $status): JsonResponse
    {
        return new JsonResponse(['error' => $code, 'message' => $message], $status);
    }
}
